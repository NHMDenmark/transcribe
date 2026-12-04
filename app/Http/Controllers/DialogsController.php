<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Language;
use App\Models\Dialog;
use Auth;

class DialogsController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Values for one dialog identifier across every language, keyed by iso2.
     * Fetched on demand (via AJAX) to populate the inline edit modal, so a
     * page with many dialogs doesn't have to preload every language's text
     * for every one of them.
     *
     * @param  string  $identifier
     * @return \Illuminate\Http\JsonResponse
     */
    public function values($identifier)
    {
        if (!Auth::check() || !\Illuminate\Support\Facades\Gate::allows('edit-dialogs')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $values = [];
        foreach (Language::all() as $language) {
            $entry = Dialog::where('identifier', '=', $identifier)->where('language', '=', $language->iso2)->first();
            $values[$language->iso2] = $entry ? $entry->text : '';
        }

        return response()->json($values);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {

        $languages = Language::all();
        foreach ($languages as $language) {
            $dialog = Dialog::where('identifier', '=', $request->identifier)->where('language', '=', $language->iso2)->first();

            if (!isset($dialog)) {
                // Create dialog
                $dialog = new Dialog;
                $dialog->identifier = $request->identifier;
                $dialog->language = $language->iso2;
            }

            $dialog->text = $request->input($language->iso2);
            $dialog->user_id = auth()->user()->id;
            $dialog->save();
        }

        return redirect()->back()->with('success', 'Dialog submitted');
    }
    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($language_id)
    {
        if (!\Illuminate\Support\Facades\Gate::allows('edit-dialogs')) {
            return redirect('/')->with('error', 'Unauthorized Page');
        }

        $language = Language::findOrFail($language_id);
        $dialogs = Dialog::where('language', '=', $language->iso2)->get();
        $master_iso2 = Language::where('master', '=', '1')->value('iso2');
        $masterdialogs = $master_iso2 ? Dialog::where('language', '=', $master_iso2)->get()->toarray() : [];

        return view('languages.dialogsedit')->with('dialogstoedit', $dialogs)->with('masterdialogs', $masterdialogs);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request)
    {
        $dialog = Dialog::find($request->id);
        $dialog->text = $request->editval;

        $dialog->save();

        return redirect()->back()->with('success', 'Dialog updated');
    }
}
