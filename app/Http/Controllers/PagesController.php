<?php

namespace App\Http\Controllers;

use App\Models\Week_report;
use App\Models\User;
use App\Models\Comments;
use App\Models\Project;
use DB;

class PagesController extends Controller
{
	public
	function index()
	{

		$title = 'Welcome To Collaborative Platform!';

		// active projects that are not finished yet, the least advanced first
		$projects = Project::orderBy('created_at', 'desc')->where('active', '=', 1)->get()
			->reject(fn ($project) => $project->completed_percent == 100)
			->sortBy('completed_percent');

		$top_contributors = $this->top_contributors();

		$year_week = app(\App\Services\WeeklyReport::class)->lastWeek()[2];
		$top_contributors_week = $this->top_contributors_week($year_week);

		$recent_comments = Comments::where('status', '=', 1)->orderBy('id', 'desc')->limit(5)->get();
		foreach ($recent_comments as $recent_comment) {
			
			$comment_images = $recent_comment->specimen->images ?? null;
			
			$images = explode('|', $comment_images);

			$recent_comment->thumbnail = $images[0];
		}

		return view('pages.index')->with('projects', $projects)->with('top_contributors', $top_contributors)->with('top_contributors_week', $top_contributors_week)->with('recent_comments', $recent_comments);
	}

	public function top_contributors()
	{
		$top_contributors = User::where(DB::raw("validated + rejected + submitted"), '!=', 0)->orderBy(DB::raw("validated + rejected + submitted"), 'desc')->paginate(10);

		return $top_contributors;
	}

	public function top_contributors_week($year_week)
	{
		$top_contributors_week = Week_report::orderBy('total', 'DESC')->where('year_week', '=', $year_week)->where('total', '!=', 0)->paginate(10);

		return $top_contributors_week;
	}
}
