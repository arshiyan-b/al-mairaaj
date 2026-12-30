<?php

namespace App\Models;

use App\Mail\AcademyMessage;
use App\Support\MailLater;
use App\Support\PersonName;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;

class Teacher extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'application_id',
        'user_created',
        'user_id',
        'status',
        'can_create_courses',
        'is_active',
    ];

    protected $casts = [
        'can_create_courses' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'application',
    ];

    protected $appends = [
        'picture_url',
    ];

    protected static function booted(): void
    {
        // The login account carries its own copy of the name.
        static::saved(function (self $teacher) {
            if ($teacher->wasChanged('name')) {
                $teacher->user?->update(['name' => $teacher->name]);
            }
        });
    }

    /** Always stored as "Ahmed Ali", however it was typed. */
    protected function name(): Attribute
    {
        return Attribute::set(fn ($value) => PersonName::format($value));
    }

    /** Shown to students and able to log in. Separate from being approved. */
    public function isActive(): bool
    {
        return $this->is_active !== false;
    }

    /** Where to write to them: their profile's address, or else their login's. */
    public function contactEmail(): ?string
    {
        return $this->profile?->email ?: $this->user?->email;
    }

    /** Whether someone else already logs in, or registered, with this email. */
    public function emailTaken(string $email): bool
    {
        return User::where('email', $email)->when($this->user_id, fn ($q) => $q->whereKeyNot($this->user_id))->exists()
            || Student::where('email', $email)->exists();
    }

    /**
     * Make the login email the one on the profile, and tell the teacher at
     * both addresses. False if nothing changed, e.g. because it is taken.
     */
    public function syncLoginEmail(): bool
    {
        $user = $this->user;
        $new = $this->profile?->email;

        if (! $user || ! $new || strcasecmp($user->email, $new) === 0 || $this->emailTaken($new)) {
            return false;
        }

        $old = $user->email;
        $user->update(['email' => $new]);

        foreach ([$new, $old] as $address) {
            MailLater::to($address, new AcademyMessage(
                'Your login email has changed',
                "You now log in to the teacher portal with {$new} instead of {$old}. Your password is still the same.\n\nIf you didn't expect this, please contact the academy.",
                $this->name,
                'teacher',
            ));
        }

        return true;
    }

    /** For forms that edit the profile: a new email must be free to log in with. */
    public function freeEmailRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (strcasecmp((string) $value, (string) $this->profile?->email) !== 0 && $this->emailTaken((string) $value)) {
                $fail('Another account already uses that email.');
            }
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function application()
    {
        return $this->belongsTo(TeacherApplication::class, 'application_id');
    }
    public function allowed_classes()
    {
        return $this->hasMany(AllowedClass::class);
    }

    public function wallet()
    {
        return $this->hasOne(TeacherWallet::class);
    }

    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    /**
     * Curriculum subject IDs the admin has allowed this teacher to teach,
     * across all of their assigned grades.
     */
    public function allowedCurriculumSubjectIds(): array
    {
        return $this->allowed_classes
            ->flatMap(fn ($class) => $class->curriculum_subject_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function profile()
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function getPictureUrlAttribute()
    {
        $picture = $this->application?->teacherDocs
            ?->firstWhere('type', 'picture');

        if (! $picture) {
            return null;
        }

        return Storage::disk('public')->url($picture->file_path);
    }
}