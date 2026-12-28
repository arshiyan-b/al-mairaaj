<?php

namespace App\Http\Controllers;

use App\Mail\AcademyMessage;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/** Lets an admin write to the students or teachers they tick. */
class AdminEmailController extends Controller
{
    /**
     * The page sends a few people per request, one request after another. So a
     * long list can't time out, needs no queue worker, and shows its progress.
     */
    public const PER_REQUEST = 3;

    public function create(string $audience)
    {
        return view('admin.emails.create', [
            'audience' => $audience,
            'people' => $this->people($audience),
            'perRequest' => self::PER_REQUEST,
        ]);
    }

    /** Returns which of the given people were emailed and which were not. */
    public function send(Request $request, string $audience)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:150',
            'message' => 'required|string|max:10000',
            'ids' => 'required|array|min:1|max:'.self::PER_REQUEST,
            'ids.*' => 'integer|distinct',
        ]);

        [$sent, $failed] = $this->people($audience, $data['ids'])
            ->filter(fn ($person) => $person['email'])
            ->partition(fn ($person) => rescue(function () use ($person, $data, $audience) {
                Mail::to($person['email'])->send(new AcademyMessage(
                    $data['subject'], $data['message'], $person['greeting'], str($audience)->singular()->value(),
                ));

                return true;
            }, false));

        return response()->json([
            'sent' => $sent->pluck('id')->values(),
            // Includes anyone deleted or left without an email since the page opened.
            'failed' => collect($data['ids'])->map(fn ($id) => (int) $id)->diff($sent->pluck('id'))->values(),
        ]);
    }

    /** `ready` means a verified student or an active teacher; the page shows those first. */
    private function people(string $audience, ?array $ids = null): Collection
    {
        $people = $audience === 'students'
            ? Student::query()
                ->when($ids, fn ($query) => $query->whereKey($ids))
                ->orderBy('first_name')->orderBy('last_name')->get()
                ->map(fn (Student $student) => [
                    'id' => $student->id,
                    'name' => $student->full_name,
                    'greeting' => $student->first_name ?: 'student',
                    'email' => $student->email,
                    'ready' => (bool) $student->otp_verified,
                ])
            : Teacher::with(['profile', 'user:id,email'])
                ->when($ids, fn ($query) => $query->whereKey($ids))
                ->orderBy('name')->get()
                ->map(fn (Teacher $teacher) => [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'greeting' => $teacher->name,
                    'email' => $teacher->profile?->email ?: $teacher->user?->email,
                    'ready' => $teacher->isActive(),
                ]);

        return $people->toBase();
    }
}
