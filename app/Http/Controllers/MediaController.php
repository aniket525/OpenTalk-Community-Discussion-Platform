<?php

namespace App\Http\Controllers;

use App\Models\PostMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function show(Request $request, PostMedia $postMedia): BinaryFileResponse|StreamedResponse
    {
        $postMedia->loadMissing([
            'post.thread.category',
            'post.author.privacySettings',
            'post.group',
            'post.community',
        ]);

        $post = $postMedia->post;
        abort_if(! $post || $post->trashed(), 404);
        abort_unless(Gate::forUser($request->user())->allows('view', $post), 403);

        $path = ltrim((string) $postMedia->path, '/');
        abort_if($path === '' || str_contains($path, '..'), 404);

        $disk = $postMedia->disk ?: 'public';
        $storage = Storage::disk($disk);
        abort_unless($storage->exists($path), 404);

        $headers = [
            'Content-Type' => $postMedia->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ];

        $fullPath = $storage->path($path);
        if (is_string($fullPath) && is_file($fullPath)) {
            return response()->file($fullPath, $headers);
        }

        return $storage->response($path, null, $headers);
    }
}
