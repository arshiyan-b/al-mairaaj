<?php

namespace App\Services;

use App\Models\Book;
use Illuminate\Support\Facades\Storage;

class BookService
{
    public function getBooks()
    {
        return Book::with([
            'grade',
            'curriculumSubject',
        ])
            ->latest()
            ->get();
    }

    public function getBook(Book $book)
    {
        return $book->load([
            'grade',
            'curriculumSubject',
        ]);
    }

    public function createBook(array $data)
    {
        $data['file_path'] = $data['file']->store('books', 'private');

        unset($data['file']);

        return Book::create($data);
    }

    public function updateBook(Book $book, array $data)
    {
        if (isset($data['file'])) {
            if ($book->file_path) {
                Storage::disk('private')->delete($book->file_path);
            }

            $data['file_path'] = $data['file']->store('books', 'private');
        }

        unset($data['file']);

        $book->update($data);

        return $book->fresh();
    }

    public function deleteBook(Book $book)
    {
        if ($book->file_path) {
            Storage::disk('private')->delete($book->file_path);
        }

        return $book->delete();
    }

    public function downloadBook(Book $book)
    {
        abort_unless(
            $book->file_path &&
            Storage::disk('private')->exists($book->file_path),
            404
        );

        return Storage::disk('private')->download(
            $book->file_path,
            $book->name . '.pdf'
        );
    }
}