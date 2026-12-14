<?php

namespace App\Http\Controllers;

use App\Support\Crypto\EncryptedFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menampilkan file privat terenkripsi di web admin.
 *
 * Tautan dibuat server (EncryptedFiles::temporaryUrl) hanya di halaman yang boleh dilihat akun itu,
 * bertanda tangan, kedaluwarsa dalam beberapa menit, dan terikat ke akun pembuatnya.
 */
class SecureFileController extends Controller
{
    /** Folder yang boleh disajikan lewat tautan ini. */
    private const ALLOWED_PREFIXES = ['attendance/', 'employees/photos/', 'requests/'];

    public function __invoke(Request $request, EncryptedFiles $files, string $path): Response
    {
        abort_unless((string) $request->query('u') === (string) $request->user()?->getAuthIdentifier(), 403);
        abort_if(str_contains($path, '..') || ! Str::startsWith($path, self::ALLOWED_PREFIXES), 404);

        return $files->response($path);
    }
}
