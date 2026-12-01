<?php

namespace App\Http\Controllers;

use App\Service\FileService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/files/{uuid}: no session (an <img> sends no bearer token). The `signed:relative` middleware checks
 * the link FileService signed for that uuid + company, and it expires.
 */
class FileController extends Controller
{
    public function show(Request $request, string $uuid, FileService $files): StreamedResponse
    {
        return $files->response($uuid, (int) $request->query('company'));
    }
}
