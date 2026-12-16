<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ChunkedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Receives one piece of a file that is being uploaded for a share. */
class ShareChunkController extends Controller
{
    public function __invoke(Request $request, ChunkedUpload $uploads): JsonResponse
    {
        $data = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'offset' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:'.(int) ceil(ChunkedUpload::chunkBytes() / 1024)],
        ]);

        if (ChunkedUpload::diskIsNearlyFull()) {
            return response()->json(['message' => 'The server is almost out of disk space. Delete some old shares first.'], 507);
        }

        $userId = $request->user()->id;
        $offset = (int) $data['offset'];

        if ($offset + $data['chunk']->getSize() > ChunkedUpload::maxBytes()) {
            return response()->json(['message' => 'That file is larger than the '.config('site.shares.max_file_mb').' MB limit.'], 413);
        }

        $received = $uploads->append($userId, $data['upload_id'], $offset, $data['chunk']);

        // Not where the browser thought it was: tell it where to carry on from.
        if ($received === null) {
            return response()->json(['received' => $uploads->size($userId, $data['upload_id'])], 409);
        }

        return response()->json(['received' => $received]);
    }
}
