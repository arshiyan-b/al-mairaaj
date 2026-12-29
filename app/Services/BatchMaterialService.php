<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Models\LiveClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Videos and documents of a batch, or of a single live class. */
class BatchMaterialService extends PiecewiseUploadService
{
    public const VIDEOS = ['mp4', 'mov', 'm4v', 'webm'];

    private const OFFICE = 'application/vnd.openxmlformats-officedocument.';

    /** extension => [type, how such a file starts] */
    private const DOCUMENTS = [
        'pdf' => ['application/pdf', '%PDF'],
        'docx' => [self::OFFICE.'wordprocessingml.document', "PK\x03\x04"],
        'pptx' => [self::OFFICE.'presentationml.presentation', "PK\x03\x04"],
        'xlsx' => [self::OFFICE.'spreadsheetml.sheet', "PK\x03\x04"],
        'doc' => ['application/msword', "\xD0\xCF\x11\xE0"],
        'ppt' => ['application/vnd.ms-powerpoint', "\xD0\xCF\x11\xE0"],
        'xls' => ['application/vnd.ms-excel', "\xD0\xCF\x11\xE0"],
        'jpg' => ['image/jpeg', "\xFF\xD8\xFF"],
        'jpeg' => ['image/jpeg', "\xFF\xD8\xFF"],
        'png' => ['image/png', "\x89PNG"],
    ];

    /** What browsers show themselves; anything else is downloaded. */
    private const VIEWABLE = ['application/pdf', 'image/jpeg', 'image/png'];

    public function __construct(
        private BatchEnrollmentService $enrollments,
        private LiveClassEnrollmentService $classEnrollments,
    ) {}

    public function canManage(User $user, Batch|LiveClass $owner): bool
    {
        return match ($user->role?->slug) {
            'admin' => true,
            'teacher' => $owner instanceof LiveClass
                ? $owner->isTaughtBy($user->teacher)
                : $user->teacher && $user->teacher->id === $owner->teacher_id,
            default => false,
        };
    }

    /** What is shared for one class is only for the students enrolled in that class. */
    public function canView(User $user, Batch|LiveClass $owner): bool
    {
        if ($user->role?->slug === 'student') {
            return $user->student && ($owner instanceof LiveClass
                ? $this->classEnrollments->isEnrolled($owner->id, $user->student->id)
                : $this->enrollments->isStudentEnrolled($user->student->id, $owner->id));
        }

        return $this->canManage($user, $owner);
    }

    public static function extensions(): array
    {
        return [...self::VIDEOS, ...array_keys(self::DOCUMENTS)];
    }

    public function isViewable(BatchMaterial $material): bool
    {
        return in_array($material->mime_type, self::VIEWABLE, true);
    }

    public function start(Batch|LiveClass $owner, User $user, array $data): BatchMaterial
    {
        $extension = strtolower(pathinfo($data['filename'], PATHINFO_EXTENSION));

        if (! in_array($extension, self::extensions(), true)) {
            $this->fail('Please choose a video (MP4, MOV, WebM), PDF, Word, PowerPoint or Excel file, or a JPG or PNG picture.');
        }

        $type = in_array($extension, self::VIDEOS, true) ? 'video' : 'document';

        if ($type === 'document' && $data['size'] > config('recordings.document_max_bytes')) {
            $this->fail('A document can be up to '.(config('recordings.document_max_bytes') / 1024 ** 2).' MB.');
        }

        $column = $owner instanceof LiveClass ? 'live_class_id' : 'batch_id';

        return $this->begin(BatchMaterial::class, [$column => $owner->id], $user, $data, ['type' => $type]);
    }

    protected function mimeType(Model $upload, string $start): ?string
    {
        if ($upload->type === 'video') {
            return $this->videoType($start);
        }

        [$mime, $beginning] = self::DOCUMENTS[$upload->extension];

        return str_starts_with($start, $beginning) ? $mime : null;
    }

    protected function extension(Model $upload): string
    {
        return $upload->extension;
    }

    protected function wrongTypeMessage(Model $upload): string
    {
        return $upload->type === 'video'
            ? self::NOT_A_VIDEO
            : 'This file is damaged or is not really a .'.$upload->extension.' file. Open it on your computer and save it again.';
    }
}
