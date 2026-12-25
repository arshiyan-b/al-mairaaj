import { useState, useEffect } from "react";
import { Search, User, LogOut, Menu, X, Wallet, Megaphone } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { useIsMobile } from "@/hooks/useIsMobile";
import { Navbar } from "./Navbar";
import { Link } from "react-router-dom";
import { PROFILE_URL, WALLET_URL, prefetchOn } from "@/lib/pageData";
import logo from "../assets/logo.png";

export const Header = ({ username }) => {
  const [isSearchExpanded, setIsSearchExpanded] = useState(false);
  const [isMobileMenuOpen, setIsMobileMenuOpen] = useState(false);
  const [logoutRoute, setLogoutRoute] = useState("");
  const [csrfToken, setCsrfToken] = useState("");
  const [loading, setLoading] = useState(false);
  const isMobile = useIsMobile();

  useEffect(() => {
    // Get logout route and CSRF token from the page
    if (window.logoutRoute && window.csrfToken) {
      setLogoutRoute(window.logoutRoute);
      setCsrfToken(window.csrfToken);
    } else {
      const appDiv = document.getElementById("app");
      if (appDiv?.dataset?.logoutRoute && appDiv?.dataset?.csrf) {
        setLogoutRoute(appDiv.dataset.logoutRoute);
        setCsrfToken(appDiv.dataset.csrf);
      }
    }
  }, []);

  const handleLogout = async () => {
    if (!logoutRoute || !csrfToken) {
      console.error("Logout route or CSRF token not found");
      // Fallback: just redirect to login
      window.location.href = "/login";
      return;
    }

    setLoading(true);

    try {
      const form = document.createElement("form");
      form.method = "POST";
      form.action = logoutRoute;

      // Add CSRF token
      const csrfInput = document.createElement("input");
      csrfInput.type = "hidden";
      csrfInput.name = "_token";
      csrfInput.value = csrfToken;
      form.appendChild(csrfInput);

      document.body.appendChild(form);
      form.submit();
    } catch (error) {
      console.error("Logout error:", error);
      // Fallback: redirect to login
      window.location.href = "/login";
    }
  };

  return (
    <header className="bg-white border-b border-gray-700  top-0 z-50">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex items-center justify-between h-16">
          {/* Left side: Mobile menu + logo */}
          <div className="flex items-center gap-4">
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setIsMobileMenuOpen(!isMobileMenuOpen)}
              className="md:hidden text-black hover:bg-gray-700"
              aria-label="Toggle menu"
            >
              {isMobileMenuOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
            </Button>

            {/* <span className="text-xl font-bold text-teal-700">AL-Mairaaj</span> */}
            <Link to="/dashboard" className="flex items-center gap-2 hover:opacity-80 transition">
              <img src={logo} alt="Al Mairaaj" className="w-56 h-auto" />
            </Link>
          </div>

          {/* Right side: Profile */}
          <div className="flex items-center gap-2">
            {/* Username text (hidden on mobile) */}
            <p className="hidden md:block">{username?.name || "Guest"}</p>

            {/* Avatar dropdown */}
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button
                  variant="ghost"
                  className="relative h-8 w-8 rounded-full hover:bg-gray-700"
                  aria-label="User profile"
                >
                  <Avatar className="h-8 w-8">
                    <AvatarImage src="" alt={username.name} />
                    <AvatarFallback className="bg-teal-700 text-white text-sm">
                      {username?.name?.charAt(0).toUpperCase() || "G"}
                    </AvatarFallback>
                  </Avatar>
                </Button>
              </DropdownMenuTrigger>

              <DropdownMenuContent className="w-56" align="end">
                <Link to="/profile" className="w-full" {...prefetchOn(PROFILE_URL)}>
                  <DropdownMenuItem className="cursor-pointer">
                    <User className="h-4 w-4 mr-2" /> My Profile
                  </DropdownMenuItem>
                </Link>
                <Link to="/wallet" className="w-full" {...prefetchOn(WALLET_URL)}>
                  <DropdownMenuItem className="cursor-pointer">
                    <Wallet className="h-4 w-4 mr-2" /> Wallet
                  </DropdownMenuItem>
                </Link>
                <DropdownMenuItem>
                  <Megaphone className="h-4 w-4 mr-2" /> Announcements
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                  className="text-red-600 cursor-pointer"
                  onClick={handleLogout}
                  disabled={loading}
                >
                  <LogOut className="h-4 w-4 mr-2" /> {loading ? "Logging out..." : "Logout"}
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </div>


      </div>
      {/* Navbar receives BOTH props */}
      <Navbar
        isMobileMenuOpen={isMobileMenuOpen}
        setIsMobileMenuOpen={setIsMobileMenuOpen}
      />
    </header>
  );
};
