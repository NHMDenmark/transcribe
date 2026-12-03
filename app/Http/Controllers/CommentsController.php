<?php

namespace App\Http\Controllers;

use App\Models\Comment;


class CommentsController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth', ['except' => ['index', 'show']]);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {

        $groups = Comment::where( 'status', '=', 1 )->latest('created_at')->groupBy('specimen_id','field_id')->paginate(10);

        foreach($groups as $group)
        {
            $group['comments'] =  Comment::where( 'status', '=', 1 )->where('specimen_id', '=', $group->specimen_id)->where('field_id', '=', $group->field_id)->orderBy('created_at','asc')->get();
        }

        return view('comments.index')->with('groups', $groups);
    }
}
