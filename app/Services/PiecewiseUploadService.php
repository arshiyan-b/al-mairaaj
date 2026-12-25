<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Large files arrive in small pieces: that works whatever upload limits the
 * server has, and an interrupted upload carries on from where it stopped.
 * The models use the StoredPrivately trait.
 */
abstract class PiecewiseUploadService
{
    protected const NOT_A_VIDEO = 'This is not an MP4, MOV or WebM video. If you recorded with OBS (.mkv), use File > Remux Recordings in OBS first.';

    /** The type of the file judged by its first bytes, or null if it isn't accepted. */
    abstract protected function mimeType(Model $upload, string $start): ?string;

    abstract protected function extension(Model $upload): string;

    abstract protected function wrongTypeMessage(Model $upload): string;

    /**
     * Begin an upload, or continue the same person's unfinished one.
     *
     * @param  class-string<Model>  $model
     * @param  array  $owner  what it belongs to, e.g. ['batch_id' => 4]
     * @param  array  $data  title, filename, size
     */
    protected function begin(string $model, array $owner, User $user, array $data, array $extra = []): Model
    {
        $file = $owner + [
            'uploaded_by' => $user->id,
            'original_filename' => $data['filename'],
            'file_size' => $data['size'],
            'status' => 'uploading',
        ];

        if ($unfinished = $model::where($file)->latest('id')->first()) {
            $unfinished->update(['title' => $data['title']]);
            $unfinished->touch();

            return $unfinished;
        }

        // Clear out uploads nobody came back to finish.
        $model::where('status', 'uploading')->where('updated_at', '<', now()->subDays(2))->get()->each->delete();

        $folder = (new $model)->getTable();
        $disk = $model::disk();
        $disk->makeDirectory($folder);

        if (disk_free_space($disk->path($folder)) - $data['size'] < config('recordings.keep_free_bytes')) {
            $this->fail('The server does not have enough free space for this file. Please tell the administrator.');
        }

        return $model::create($file + $extra + [
            'title' => $data['title'],
            'path' => $folder.'/'.Str::uuid().'.part',
        ]);
    }

    public function received(Model $upload): int
    {
        $file = $upload::disk()->path($upload->path);
        clearstatcache(true, $file);

        return is_file($file) ? filesize($file) : 0;
    }

    /**
     * Add the next piece. Returns how many bytes the server now has; if the
     * piece didn't start there, nothing is written and the browser continues
     * from the returned position.
     *
     * @param  resource  $input
     */
    public function append(Model $upload, $input, int $offset): int
    {
        $file = fopen($upload::disk()->path($upload->path), 'c+b');
        flock($file, LOCK_EX);

        try {
            fseek($file, 0, SEEK_END);
            if (ftell($file) !== $offset) {
                return ftell($file);
            }

            $written = stream_copy_to_stream($input, $file, $upload->file_size - $offset + 1);

            if ($written === false || $offset + $written > $upload->file_size) {
                ftruncate($file, $offset);
                $this->fail('This is not the file the upload started with. Please choose it again.');
            }
            fflush($file);

            if ($offset === 0 && $written) {
                rewind($file);
                $upload->mime_type = $this->mimeType($upload, fread($file, 64));

                if (! $upload->mime_type) {
                    $upload->delete();
                    $this->fail($this->wrongTypeMessage($upload));
                }
            }

            $total = $offset + $written;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }

        if ($total === (int) $upload->file_size) {
            $final = Str::replaceLast('.part', '.'.$this->extension($upload), $upload->path);
            $upload::disk()->move($upload->path, $final);
            $upload->path = $final;
            $upload->status = 'ready';
        }

        $upload->updated_at = now();
        $upload->save();

        return $total;
    }

    /** The biggest piece PHP will accept, up to our own preference. */
    public function chunkBytes(): int
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return max(256 * 1024, (int) min(config('recordings.chunk_bytes'), $limit > 0 ? $limit * 0.9 : PHP_INT_MAX));
    }

    /** Judged by the file's first bytes, not its name. */
    protected function videoType(string $start): ?string
    {
        if (substr($start, 4, 4) === 'ftyp') {
            $brand = substr($start, 8, 4);

            return preg_match('/^(M4A|M4B|hei|hev|mif|msf|avi[fs])/i', $brand) ? null : 'video/mp4';
        }

        // Older QuickTime files can start straight with one of these blocks.
        if (in_array(substr($start, 4, 4), ['moov', 'mdat', 'wide', 'free'], true)) {
            return 'video/mp4';
        }

        return str_starts_with($start, "\x1A\x45\xDF\xA3") && str_contains($start, 'webm') ? 'video/webm' : null;
    }

    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
