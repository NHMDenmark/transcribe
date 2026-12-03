<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Models\Field;
use App\Models\ValidatedField;

class ValidationController extends Controller
{
	/**
	 * Create a new controller instance.
	 *
	 * @return void
	 */
	public

	function __construct()
	{
		$this->middleware('auth');
	}

	/**
	 * Display a listing of the resource.
	 *
	 * @return \Illuminate\Http\Response
	 */
public function index(Request $request)
{
    // Usamos 'with' para evitar o problema N+1 ao carregar os nomes dos fields.
    // 'specimen' was only ever loaded to (mis)guess project_id — the column
    // itself is used directly now, so it's no longer needed here.
    // 'field.mapping' lets the view grey out the Sync button for fields with
    // no API mapping configured, instead of linking to a sync attempt that's
    // guaranteed to fail with "no API mapping".
    $query = ValidatedField::with(['field.mapping']);

    // Root/admin see everything; a project manager only reaches this list to resolve
    // conflicts, and only for the projects they manage.
    if (!Gate::allows('run-sync')) {
        abort_unless(Gate::allows('resolve-conflicts'), 403);
        $query->whereIn('project_id', auth()->user()->managedProjectIds());
    }

    // Filter by ID
    if ($request->filled('id')) {
        $query->where('id', $request->id);
    }

    // Filter by project ('none' = rows without one)
    if ($request->filled('project_id')) {
        if ($request->project_id === 'none') {
            $query->where(function ($q) {
                $q->whereNull('project_id')->orWhere('project_id', 0);
            });
        } else {
            $query->where('project_id', (int) $request->project_id);
        }
    }

    // Filter by Specimen ID
    if ($request->filled('specimen_id')) {
        $query->where('specimen_id', 'like', '%' . $request->specimen_id . '%');
    }

    // Filter by Value
    if ($request->filled('value')) {
        $query->where('value', 'like', '%' . $request->value . '%');
    }

    // Filter by Field (Dropdown)
    if ($request->filled('field_id')) {
        $query->where('field_id', $request->field_id);
    }

    // Filter by Status
    if ($request->filled('status')) {
        $query->where('status', $request->status);
    }

    // Sorting
    // only the columns the list offers; anything else in the address falls back to the default
    $allowed_sorts = ['id', 'specimen_id', 'project_id', 'field_id', 'position', 'value', 'status', 'created_at', 'updated_at', 'user_id'];
    $sort = in_array($request->get('sort'), $allowed_sorts, true) ? $request->get('sort') : 'id';
    $direction = $request->get('direction') === 'asc' ? 'asc' : 'desc';
    $query->orderBy($sort, $direction);

    $collaborative_fields = $query->paginate(20)->withQueryString();
    $fields = Field::orderBy('name', 'asc')->get();

    // the projects to choose from: all for root/admin, only their own for a project manager
    $projects = \App\Models\Project::orderBy('name')
        ->when(!Gate::allows('run-sync'), fn($q) => $q->whereIn('id', auth()->user()->managedProjectIds()))
        ->get(['id', 'name']);

    return view('validation.dashboard', compact('collaborative_fields', 'fields', 'projects'));
}

	function validated_json(Request $request)
	{
		$start_id = 0;
		if (isset($request->start_id)) {
			$start_id = $request->start_id;
		}
		$per_page = null;
		if (isset($request->per_page)) {
			$per_page = $request->per_page;
		}

		$validated = ValidatedField::where('id', '>', $start_id)->where('status', '=', 1)->simplePaginate($per_page)->appends(request()->query());
		foreach($validated as $line)
		{
			$line->field_name = $line->field->name;
			unset($line->field);
		}

		return response()->json($validated);
	}

	function validated_csv(Request $request)
	{
		$start_id = 0;
		if (isset($request->start_id)) {
			$start_id = $request->start_id;
		}

		$columns = ['id', 'specimen_id', 'field_id', 'position', 'value', 'status', 'user_id', 'created_at', 'updated_at'];
		$validated = ValidatedField::with('field')->where('id', '>', $start_id)->where('status', '=', 1)->get($columns);

		// written straight to the response: no file left behind, and two downloads at once do not mix
		return response()->streamDownload(function () use ($validated, $columns) {
			$out = fopen('php://output', 'w');
			fputcsv($out, array_merge($columns, ['field_name']));
			foreach ($validated as $line) {
				$row = $line->toArray();
				fputcsv($out, array_merge(array_map(fn ($c) => $row[$c] ?? null, $columns), [$line->field->name ?? '']));
			}
			fclose($out);
		}, 'validated_values.csv', ['Content-Type' => 'text/csv']);
	}

	/**
	 * Sets a validated value aside (status 7): one that is waiting to be sent, or whose last attempt
	 * failed, will not be sent to Specify. It can still be sent by hand ("Force"). Root/admin only
	 * (route middleware run-sync).
	 */
	public function ignore($id)
	{
		$record = ValidatedField::findOrFail($id);
		abort_unless(in_array((int) $record->status, [1, 3], true), 409);

		$record->status = 7;
		$record->save();

		return redirect()->back()->with('success', 'Set aside: it will not be sent to Specify');
	}
}
