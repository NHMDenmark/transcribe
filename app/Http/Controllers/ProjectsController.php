<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\Project;
use App\Models\ValidatedField;
use App\Models\Specimen;
use App\Models\Field;
use App\Models\Language;
use App\Models\Dialog;

use Maatwebsite\Excel\Facades\Excel;
use App\Http\Requests\SpecimenRequest;
use App\Imports\SpecimenImport;
use App\Services\NextPick;
use App\Services\ProjectStats;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;

use Auth;
use DB;

class ProjectsController extends Controller
{
	/**
	 * Create a new controller instance.
	 *
	 * @return void
	 */
	public
	function __construct()
	{
	}

	/** 403 unless the user may manage this project (root/admin: any; project manager: their own or given ones). */
	private function authorizeProject(?Project $project): void
	{
		abort_unless($project && Gate::allows('manage-projects', $project), 403);
	}

	/**
	 * Display a listing of the resource.
	 *
	 * @return \Illuminate\Http\Response
	 */
	public
	function index()
	{

		$projects = Project::visibleTo(Auth::user())->orderBy('created_at', 'desc')->paginate(10);

		return view('projects.index')->with('projects', $projects);
	}

	public
	function start($project_id)
	{
		//pick the next specimen; show() lands the user on the right field for their workflow
		$pick = app(NextPick::class)->for($project_id);
		$specimen_id = $pick['specimen_id'] ?? '';

		if ($specimen_id != '') {
			return redirect('/projects/' . $project_id . '/' . $specimen_id);
		} else {
			return redirect('/projects')->with('warning', 'no_specimen');
		}
	}

	/**
	 * Show the form for creating a new resource.
	 *
	 * @return \Illuminate\Http\Response
	 */
	public
	function create()
	{
		abort_unless(Gate::allows('manage-projects'), 403);

		$project = new Project;
		//
		return view('projects.create', [
			'project' => $project,
			'api_schema' => API_get_schema(),
		]); //returns the view with posts
	}

	/**
	 * Store a newly created resource in storage.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @return \Illuminate\Http\Response
	 */
	public
	function store(Request $request)
	{

		$this->validate($request, [
			'name' => 'required',
			'cover_image' => 'image|mimes:jpg,jpeg,png,gif,webp|nullable|max:1999'
		]);

		if ($request->project_id != '') {
			$project = Project::find($request->project_id);
			$this->authorizeProject($project);
		} else {
			// Create Project
			abort_unless(Gate::allows('manage-projects'), 403);
			$project = new Project;
		}

		// Handle File Upload
		if ($request->hasFile('cover_image')) {
			// The file lands in public/: its name is made here, and its extension comes from what the file really is,
			// never from the name it was sent with (an image named x.html, with a script inside, would be served as a page).
			$file = $request->file('cover_image');
			$filename = \Illuminate\Support\Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'cover';
			$extension = strtolower($file->guessExtension()) === 'jpeg' ? 'jpg' : strtolower($file->guessExtension());
			$fileNameToStore = $filename . '_' . time() . '.' . $extension;
			$file->storeAs('cover_images', $fileNameToStore);
		} else {
			// keep the existing cover image when editing without picking a new file
			$fileNameToStore = $project->cover_image ?? 'noimage.jpg';
		}

		if (isset($request->active)) {
			$active = 1;
		} else {
			$active = 0;
		}

		$project->active = $active;
		$project->name = $request->input('name');
		if (!$project->exists) {
			$project->user_id = auth()->user()->id; // the creator stays the owner on later edits
		}
		$project->cover_image = $fileNameToStore;
		$project->field_view_default = in_array($request->input('field_view_default'), ['single', 'all'], true)
			? $request->input('field_view_default')
			: null;
		$project->sync_root_table = $request->input('sync_root_table') ?: 'collectionobject';
		$project->sync_root_field = $request->input('sync_root_field') ?: 'catalognumber';
		$project->specify_collection = $request->filled('specify_collection') ? (string) (int) $request->input('specify_collection') : null;
		if ($request->has('others_panel_audience')) {
			$project->others_panel_audience = in_array($request->input('others_panel_audience'), Project::OTHERS_PANEL_AUDIENCES, true)
				? $request->input('others_panel_audience')
				: 'project_manager';
		}
		$project->sync_overwrite = $request->input('sync_overwrite') === 'keep_existing' ? 'keep_existing' : 'overwrite';
		$project->sync_compare_case_insensitive = $request->boolean('sync_compare_case_insensitive');
		if (Gate::allows('run-sync') && $request->has('auto_sync_present')) {
			$this->saveAutoSync($request, $project);
		}
		$decimals = $request->input('sync_compare_round_decimals');
		$project->sync_compare_round_decimals = is_numeric($decimals) ? max(0, min(10, (int) $decimals)) : null;
		$project->save();

		// who else may manage it: root/admin and the project's own managers (its creator included) decide,
		// and only users that hold the project manager role can be given it; the creator is not in this list
		if (Gate::allows('manage-projects', $project) && $request->has('managers_present')) {
			$project->managers()->sync(
				\App\Models\User::where('role', 'project_manager')->whereIn('id', (array) $request->input('managers', []))->pluck('id')->all()
			);
		}

		//save the dialogs for each language
		$dialogs = array('title', 'abstract', 'body');
		$languages = Language::get();

		foreach ($dialogs as $dialog) {
			foreach ($languages as $language) {
				$dialog_identifier = 'project_' . $dialog . '_' . $project->id;
				$dialog_project_form_name = 'project_' . $dialog . '_' . $language->iso2;
				$dialog_project = Dialog::where('identifier', '=', $dialog_identifier)->where('language', '=', $language->iso2)->first();
				if (!isset($dialog_project)) {
					$dialog_project = new Dialog;
					$dialog_project->identifier = $dialog_identifier;
					$dialog_project->language = $language->iso2;
				}
				$dialog_project->text = $request->$dialog_project_form_name;
				$dialog_project->save();
			}
		}

		return redirect('/projects')->with('success', 'Project Created');
	}

	public function data_upload_form($project_id)
	{
		$project = Project::where('id', '=', $project_id)->first(); //fetch item from DB

		$this->authorizeProject($project);

		return view('projects.upload', [
			'project' => $project
		]); //returns the view with posts

	}

	public function import(SpecimenRequest $request)
	{
		set_time_limit(180);   // a large upload of specimens takes a while
		$this->authorizeProject(Project::find($request->project_id));

		// all or nothing: a file that fails half way leaves the project's specimens as they were (a replace no
		// longer empties the project first and then stops)
		try {
			DB::transaction(function () use ($request) {
				if ($request->replace_update == 0) {
					Specimen::where('project_id', '=', $request->project_id)->delete();
				}
				Excel::import(new SpecimenImport, $request->file('file'));
			});
		} catch (\Illuminate\Validation\ValidationException $ex) {
			throw $ex;   // a row the import's rules refuse: back to the form, with the row named
		} catch (\Throwable $ex) {
			Log::error($ex);
			return redirect('/projects/' . $request->project_id . '/upload')
				->with('error', 'The file could not be imported; nothing was changed.');
		}

		//new/replaced specimens change specimens_count and possible_fields x specimens_count
		app(ProjectStats::class)->update([(int) $request->project_id]);
		return redirect('projects/' . $request->project_id . '/specimens')->with('success', 'file was imported');
	}

	public function specimens($project_id)
	{
		$project = Project::where('id', '=', $project_id)->first(); //fetch item from DB
		$this->authorizeProject($project);

		return view('projects.specimens', [
			'project' => $project
		]); //returns the view with posts

	}

	public
	function fields($project_id)
	{

		// Check for correct user
		$project = Project::find($project_id);
		if (!$project || !Gate::allows('manage-projects', $project)) {
			return redirect('/projects')->with('error', 'Unauthorized Page');
		}
		$fields = Field::orderBy('parent')->orderBy('position')->get();
		$to_remove = array();
		foreach ($fields as $field) {
			$subfields = $fields->where('parent', '=', $field->id);
			$field->subfields = $subfields;
			foreach ($subfields as $subfield) {
				$to_remove[] = $subfield->id;
			}
		}
		$fields = $fields->whereNotIn('id', $to_remove);

		return view('projects.fields')->with('project', $project)->with('fields', $fields);
	}

	public function update_fields(Request $request)
	{
		set_time_limit(180);   // deactivating fields can touch many validated values
		$project     = Project::find($request->project_id);
		$this->authorizeProject($project);
		$newFieldIds = array_map('intval', $request->input('field', []));

		// Detect removed fields: currently attached but not in the new selection
		$currentFieldIds = $project->fields->pluck('id')->map(fn($id) => intval($id))->toArray();
		$removedFieldIds = array_values(array_diff($currentFieldIds, $newFieldIds));

		$deleteDecisions = $request->input('delete_validated', []);
		$softDeletedSummary = [];

		foreach ($removedFieldIds as $fieldId) {
			if (($deleteDecisions[$fieldId] ?? '0') === '1') {
				$specimenIds = \App\Models\Specimen::where('project_id', $project->id)
					->pluck('specimen_id')
					->toArray();

				$affected = \App\Models\ValidatedField::whereIn('specimen_id', $specimenIds)
					->where('field_id', $fieldId)
					->where('status', '>', 0)
					->update(['status' => 0]);

				$fieldName = \App\Models\Field::find($fieldId)?->name ?? "field #$fieldId";
				$softDeletedSummary[] = "$fieldName ($affected records)";

				\Illuminate\Support\Facades\Log::info(
					"Soft-deleted $affected validated_fields for field_id=$fieldId, project_id={$project->id}"
				);
			}
		}

		// Update field associations
		$project->fields()->detach();
		foreach ($newFieldIds as $fieldId) {
			$project->fields()->attach($fieldId);
		}

		$project->save();

		//activating/deactivating fields changes possible_fields and, via the
		//soft-deletes above, potentially fields_completed too
		app(ProjectStats::class)->update([$project->id]);

		$message = 'Project Updated';
		if (!empty($softDeletedSummary)) {
			$message .= ' — Validated values deactivated for: ' . implode(', ', $softDeletedSummary);
		}

		return redirect('projects/' . $project->id . '/fields')->with('success', $message);
	}

	/**
	 * Display the specified resource.
	 *
	 * @param  int  $id
	 * @return \Illuminate\Http\Response
	 */
	public
	function show($id)
	{

		$project = Project::find($id);

		if ((isset($project) and ($project->id != 0))) {

			$project_specimens = DB::table('specimens')->where('project_id', '=', $project->id)->get();

			return view('projects.show')->with('project', $project)->with('project_specimens', $project_specimens);
		} else {
			return redirect('/projects');
		}
	}

	/**
	 * Show the form for editing the specified resource.
	 *
	 * @param  int  $id
	 * @return \Illuminate\Http\Response
	 */
	public
	function edit($id)
	{

		// Check for correct user
		$project = Project::find($id);
		if (!$project || !Gate::allows('manage-projects', $project)) {
			return redirect('/projects')->with('error', 'Unauthorized Page');
		}

		return view('projects.edit')->with('project', $project)->with('api_schema', API_get_schema());
	}

	/**
	 * Update the specified resource in storage.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @param  int  $id
	 * @return \Illuminate\Http\Response
	 */
	public
	function update(Request $request, $id)
	{

		// Update Project

		$project = Project::find($id);
		$this->authorizeProject($project);
		$project->fields()->detach();

		foreach ($request->input('field') as $field_id) {
			$project->fields()->attach($field_id);
		}

		$project->save();

		return redirect('/project_edit/' . $id)->with('success', 'Project Updated');
	}

	public
	function update_specimens($id)
	{
		$project = Project::find($id);

		// Check for correct user
		if (!$project || !Gate::allows('manage-projects', $project)) {
			return redirect('/projects')->with('error', 'Unauthorized Page');
		}

		$project_specimens = DB::table('specimens')->where('project_id', '=', $project->id)->get();

		return view('projects.edit_specimens')->with('project', $project)->with('project_specimens', $project_specimens);

	}

	public
	function update_specimens_submit(Request $request)
	{
		set_time_limit(180);   // a long list of specimens takes a while
		// Check for correct user
		$project_id = $request->project_id;
		$project = Project::find($project_id);

		if (!$project || !Gate::allows('manage-projects', $project)) {
			return redirect('/projects')->with('error', 'Unauthorized Page');
		}

		DB::table('specimens')->where('project_id', '=', $project_id)->delete();

		$specimens = explode(PHP_EOL, $request->specimens);

		foreach ($specimens as $specimen) {
			$specimen_image = DB::table('images')->where('CatalogNumber', '=', $specimen)->value('image_name');
			$specimens_per_sheet = substr_count($specimen_image, 'COI');
			$min_user_level = 6;
			if ($specimens_per_sheet > 1) {
				$min_user_level = 2;
			}
			if ($specimens_per_sheet == 0) {
				$min_user_level = 0;
			}

			DB::table('specimens')->insert(['project_id' => $project_id, 'specimen_id' => $specimen, 'min_user_level' => $min_user_level]);
		}

		return redirect('/projects')->with('success', 'Specimens updated');
	}

	/**
	 * Remove the specified resource from storage.
	 *
	 * @param  int  $id
	 * @return \Illuminate\Http\Response
	 */
	public
	function destroy($id)
	{
		$project = Project::find($id);

		// Check for correct user
		if (!$project || !Gate::allows('manage-projects', $project)) {
			return redirect('/projects')->with('error', 'Unauthorized Page');
		}

		// Soft-delete validated values if the admin chose to do so.
		// Affects all validated_fields whose specimen belongs to this project
		// and whose field is active for this project.
		if (request()->input('delete_validated') == 1) {
			$specimenIds = \App\Models\Specimen::where('project_id', $project->id)
				->pluck('specimen_id')
				->toArray();

			$fieldIds = $project->fields->pluck('id')->toArray();

			$affected = \App\Models\ValidatedField::whereIn('specimen_id', $specimenIds)
				->whereIn('field_id', $fieldIds)
				->where('status', '>', 0)
				->update(['status' => 0]);

			\Illuminate\Support\Facades\Log::info(
				"Soft-deleted $affected validated_fields for project_id={$project->id}"
			);
		}

		if ($project->cover_image != 'noimage.jpg') {
			// the default disk is public/ itself (config/filesystems.php), so the covers are in public/cover_images
			Storage::delete('cover_images/' . basename($project->cover_image));
		}

		$project->delete();
		return redirect('/projects')->with('success', 'Project Removed');
	}

	/**
	 * The schedule of the project's automatic sync. When it changes (or is switched on) the moments already past are
	 * marked as handled, so the project waits for the next one instead of running at once.
	 */
	private function saveAutoSync(Request $request, Project $project): void
	{
		$data = $request->validate([
			'auto_sync_frequency' => ['nullable', 'in:' . implode(',', \App\Services\AutoSyncSchedule::FREQUENCIES)],
			'auto_sync_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
			'auto_sync_weekday' => ['nullable', 'integer', 'between:0,6'],
			'auto_sync_every' => ['nullable', 'in:' . implode(',', \App\Services\AutoSyncSchedule::EVERY)],
		]);

		$before = [$project->auto_sync, $project->auto_sync_frequency, $project->auto_sync_time, $project->auto_sync_weekday, $project->auto_sync_every];

		$project->auto_sync = $request->boolean('auto_sync');
		$project->auto_sync_frequency = $data['auto_sync_frequency'] ?? $project->auto_sync_frequency ?: 'daily';
		$project->auto_sync_time = $data['auto_sync_time'] ?? $project->auto_sync_time ?: '02:00';
		$project->auto_sync_weekday = $data['auto_sync_weekday'] ?? $project->auto_sync_weekday ?? 1;
		$project->auto_sync_every = $data['auto_sync_every'] ?? $project->auto_sync_every ?: 6;

		if ($project->auto_sync && $before !== [$project->auto_sync, $project->auto_sync_frequency, $project->auto_sync_time, $project->auto_sync_weekday, $project->auto_sync_every]) {
			$project->auto_sync_last_slot = app(\App\Services\AutoSyncSchedule::class)->latestSlot($project, now(), \App\Models\Setting::current()->schedule_timezone);
		}
	}
}
