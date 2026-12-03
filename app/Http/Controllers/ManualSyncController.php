<?php

namespace App\Http\Controllers;

use App\Services\SyncRunner;
use Illuminate\Http\Request;

/**
 * The manual sync page, one record at a time. Opening it (GET) only shows the record: the one asked for by id (from
 * the validated list), or else the oldest one waiting. Sending it to Specify is a button (POST), so that following a
 * link never writes anything; "Dry run" shows what would be written without writing it. After a record is sent the
 * page offers the next one waiting. Root/admin only (route middleware run-sync).
 */
class ManualSyncController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show(SyncRunner $runner, $id = null)
    {
        return view('validation.manual', [
            'record' => $runner->manualRecord($id),
            'targetId' => $id,
            'report' => null,
            'next' => null,
        ]);
    }

    public function send(Request $request, SyncRunner $runner, $id)
    {
        $dryRun = $request->boolean('dryrun');
        $result = $runner->manual($id, $dryRun, auth()->id());

        return view('validation.manual', [
            'record' => null,
            'targetId' => $id,
            'report' => $result['report'] ?? null,
            'next' => $result['next'] ?? null,
            'dryRun' => $dryRun,
            'missing' => $result === null,
        ]);
    }
}
