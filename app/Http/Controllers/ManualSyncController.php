<?php

namespace App\Http\Controllers;

use App\Services\SyncRunner;
use Illuminate\Http\Request;

/**
 * The manual sync page: sends one validated value to Specify and shows what happened, with the next one waiting.
 * A record may be asked for by id (from the validated list); without one, the oldest waiting record is sent.
 * ?dryrun=1 shows what would be written without writing it. Root/admin only (route middleware run-sync).
 */
class ManualSyncController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show(Request $request, SyncRunner $runner, $id = null)
    {
        $targetId = $id ?? $request->query('id');
        $report = $runner->manual($targetId, (bool) $request->query('dryrun'), auth()->id());

        return view('validation.manual', ['report' => $report, 'targetId' => $targetId]);
    }
}
