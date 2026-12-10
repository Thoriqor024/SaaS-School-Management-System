<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class BookMetadata
{
    /**
     * Bibliographic details for an ISBN, or null when no provider knows it.
     *
     * @return array{isbn:string,title:string,subtitle:?string,author:?string,publisher:?string,published_year:?int,pages:?int,description:?string,cover_url:?string,subjects:array<int,string>,source:string}|null
     */
    public static function forIsbn(?string $isbn): ?array
    {
        $isbn = Isbn::toIsbn13($isbn) ?? Isbn::candidate($isbn);

        if (! $isbn) {
            return null;
        }

        $key = 'book-isbn:'.$isbn;

        try {
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $cached;
            }
        } catch (Throwable) {
            // Cache is optional; fall through to the providers.
        }

        $metadata = self::lookup($isbn);

        // Only cache hits, so a temporary provider outage is retried next time.
        if ($metadata) {
            try {
                Cache::put($key, $metadata, now()->addDays(7));
            } catch (Throwable) {
                // Ignore cache write failures.
            }
        }

        return $metadata;
    }

    protected static function lookup(string $isbn): ?array
    {
        try {
            return self::fromOpenLibrary($isbn) ?? self::fromGoogleBooks($isbn);
        } catch (Throwable) {
            return null;
        }
    }

    protected static function fromOpenLibrary(string $isbn): ?array
    {
        $response = Http::timeout(10)
            ->connectTimeout(5)
            ->acceptJson()
            ->get('https://openlibrary.org/api/books', [
                'bibkeys' => 'ISBN:'.$isbn,
                'format' => 'json',
                'jscmd' => 'data',
            ]);

        if (! $response->ok()) {
            return null;
        }

        $record = $response->json('ISBN:'.$isbn);

        if (! is_array($record) || empty($record['title'])) {
            return null;
        }

        $authors = collect($record['authors'] ?? [])->pluck('name')->filter()->take(3)->implode(', ');
        $publishers = collect($record['publishers'] ?? [])->pluck('name')->filter()->take(2)->implode(', ');
        $subjects = collect($record['subjects'] ?? [])->pluck('name')->filter()->take(6)->values()->all();
        $cover = $record['cover']['medium'] ?? $record['cover']['small'] ?? null;

        return [
            'isbn' => $isbn,
            'title' => (string) $record['title'],
            'subtitle' => $record['subtitle'] ?? null,
            'author' => $authors !== '' ? $authors : null,
            'publisher' => $publishers !== '' ? $publishers : null,
            'published_year' => self::year($record['publish_date'] ?? null),
            'pages' => isset($record['number_of_pages']) ? (int) $record['number_of_pages'] : null,
            'description' => null,
            'cover_url' => $cover ? str_replace('http://', 'https://', $cover) : null,
            'subjects' => $subjects,
            'source' => 'Open Library',
        ];
    }

    protected static function fromGoogleBooks(string $isbn): ?array
    {
        $response = Http::timeout(10)
            ->connectTimeout(5)
            ->acceptJson()
            ->get('https://www.googleapis.com/books/v1/volumes', [
                'q' => 'isbn:'.$isbn,
                'maxResults' => 1,
            ]);

        if (! $response->ok()) {
            return null;
        }

        $info = $response->json('items.0.volumeInfo');

        if (! is_array($info) || empty($info['title'])) {
            return null;
        }

        $cover = $info['imageLinks']['thumbnail'] ?? $info['imageLinks']['smallThumbnail'] ?? null;
        $description = isset($info['description'])
            ? Str::limit(strip_tags((string) $info['description']), 2000)
            : null;

        return [
            'isbn' => $isbn,
            'title' => ! empty($info['subtitle']) ? $info['title'].': '.$info['subtitle'] : (string) $info['title'],
            'subtitle' => $info['subtitle'] ?? null,
            'author' => ! empty($info['authors']) ? collect($info['authors'])->take(3)->implode(', ') : null,
            'publisher' => $info['publisher'] ?? null,
            'published_year' => self::year($info['publishedDate'] ?? null),
            'pages' => isset($info['pageCount']) ? (int) $info['pageCount'] : null,
            'description' => $description,
            'cover_url' => $cover ? str_replace('http://', 'https://', $cover) : null,
            'subjects' => array_slice((array) ($info['categories'] ?? []), 0, 6),
            'source' => 'Google Books',
        ];
    }

    protected static function year(?string $date): ?int
    {
        if ($date && preg_match('/\b(1[5-9]\d{2}|20\d{2}|2100)\b/', $date, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }
}
