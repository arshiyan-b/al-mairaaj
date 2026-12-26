use tauri::webview::NewWindowResponse;
use tauri::{AppHandle, Manager, WebviewUrl, WebviewWindowBuilder};
use tauri_plugin_opener::OpenerExt;
use url::Url;

/// The student portal. Everything else is either a live-class window or the system browser.
const PORTAL_HOST: &str = "almairaaj.com";
/// Jitsi server used for live classes; opened in an in-app window so camera/mic work.
const MEET_HOST: &str = "meet.almairaaj.com";

/// Runs when a non-student account (admin/teacher) reaches a staff-only page:
/// logs the account out and tells the user this app is for students.
const STUDENTS_ONLY_JS: &str = r#"
(async () => {
  alert("This app is for students only.\n\nTeachers and administrators, please use the Al Mairaaj website in your browser.");
  try {
    const { csrf_token } = await (await fetch("/csrf-token", { credentials: "same-origin" })).json();
    const form = document.createElement("form");
    form.method = "POST";
    form.action = "/logout";
    const token = document.createElement("input");
    token.type = "hidden";
    token.name = "_token";
    token.value = csrf_token;
    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
  } catch (e) {
    location.href = "/login";
  }
})();
"#;

fn is_portal(url: &Url) -> bool {
    url.scheme() == "https" && matches!(url.host_str(), Some(h) if h == PORTAL_HOST || h == format!("www.{PORTAL_HOST}"))
}

fn is_meet(url: &Url) -> bool {
    url.scheme() == "https" && url.host_str() == Some(MEET_HOST)
}

/// Local splash/offline page bundled with the app.
fn is_local(url: &Url) -> bool {
    matches!(url.scheme(), "tauri" | "about" | "data" | "blob")
        || matches!(url.host_str(), Some("tauri.localhost") | Some("localhost"))
}

/// Admin and teacher areas of the portal. Note `/teacher/{id}` (numeric) is the
/// student-facing teacher profile page, so it stays allowed.
fn is_staff_only(url: &Url) -> bool {
    let segments: Vec<&str> = url.path().trim_matches('/').split('/').filter(|s| !s.is_empty()).collect();
    match segments.as_slice() {
        [first, ..] if first.eq_ignore_ascii_case("admin") => true,
        [first, ..] if first.eq_ignore_ascii_case("register-as-a-teacher") => true,
        [first] if first.eq_ignore_ascii_case("teacher") => true,
        [first, id] if first.eq_ignore_ascii_case("teacher") => !id.chars().all(|c| c.is_ascii_digit()),
        [first, ..] if first.eq_ignore_ascii_case("teacher") => true,
        _ => false,
    }
}

fn open_in_browser(app: &AppHandle, url: &Url) {
    let _ = app.opener().open_url(url.as_str(), None::<&str>);
}

fn open_live_class(app: &AppHandle, url: Url) {
    let app = app.clone();
    // Building a window inside a webview callback can deadlock on Windows, so do it off-thread.
    tauri::async_runtime::spawn(async move {
        let label = format!("live-class-{}", std::time::SystemTime::now()
            .duration_since(std::time::UNIX_EPOCH)
            .map(|d| d.as_millis())
            .unwrap_or_default());
        let nav_app = app.clone();
        let _ = WebviewWindowBuilder::new(&app, label, WebviewUrl::External(url))
            .title("Al Mairaaj - Live Class")
            .inner_size(1280.0, 800.0)
            .min_inner_size(800.0, 600.0)
            .center()
            .on_navigation(move |url| {
                if is_meet(url) || is_local(url) {
                    true
                } else {
                    open_in_browser(&nav_app, url);
                    false
                }
            })
            .build();
    });
}

fn create_main_window(app: &AppHandle) -> tauri::Result<()> {
    let nav_app = app.clone();
    let popup_app = app.clone();

    WebviewWindowBuilder::new(app, "main", WebviewUrl::App("index.html".into()))
        .title("Al Mairaaj")
        .inner_size(1280.0, 820.0)
        .min_inner_size(900.0, 600.0)
        .center()
        .maximized(true)
        .on_navigation(move |url| {
            if is_local(url) {
                return true;
            }
            if is_portal(url) {
                if is_staff_only(url) {
                    if let Some(win) = nav_app.get_webview_window("main") {
                        let _ = win.eval(STUDENTS_ONLY_JS);
                    }
                    return false;
                }
                return true;
            }
            if is_meet(url) {
                open_live_class(&nav_app, url.clone());
                return false;
            }
            open_in_browser(&nav_app, url);
            false
        })
        // Live classes are opened with window.open(meeting_url, "_blank").
        .on_new_window(move |url, _features| {
            if is_meet(&url) {
                open_live_class(&popup_app, url);
            } else if is_portal(&url) && !is_staff_only(&url) {
                if let Some(win) = popup_app.get_webview_window("main") {
                    let _ = win.navigate(url);
                }
            } else if url.scheme() != "about" {
                // The website opens a blank tab first and falls back to this window when denied.
                open_in_browser(&popup_app, &url);
            }
            NewWindowResponse::Deny
        })
        .build()?;
    Ok(())
}

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    tauri::Builder::default()
        // Launching the app again focuses the existing window instead of opening a second copy.
        .plugin(tauri_plugin_single_instance::init(|app, _args, _cwd| {
            if let Some(win) = app.get_webview_window("main") {
                let _ = win.unminimize();
                let _ = win.show();
                let _ = win.set_focus();
            }
        }))
        .plugin(tauri_plugin_opener::init())
        .setup(|app| {
            create_main_window(app.handle())?;
            Ok(())
        })
        .run(tauri::generate_context!())
        .expect("error while running Al Mairaaj");
}

#[cfg(test)]
mod tests {
    use super::*;

    fn u(s: &str) -> Url {
        Url::parse(s).unwrap()
    }

    #[test]
    fn staff_routes_are_blocked() {
        assert!(is_staff_only(&u("https://almairaaj.com/admin/dashboard")));
        assert!(is_staff_only(&u("https://almairaaj.com/teacher/dashboard")));
        assert!(is_staff_only(&u("https://almairaaj.com/teacher/profile")));
        assert!(is_staff_only(&u("https://almairaaj.com/teacher/live-class/5")));
        assert!(is_staff_only(&u("https://almairaaj.com/teacher/o-level/9/batches")));
        assert!(is_staff_only(&u("https://almairaaj.com/register-as-a-teacher")));
    }

    #[test]
    fn student_routes_are_allowed() {
        for path in ["/login", "/dashboard", "/courses", "/live-classes", "/teacher/12", "/teachers", "/wallet", "/"] {
            assert!(!is_staff_only(&u(&format!("https://almairaaj.com{path}"))), "{path}");
        }
    }
}
