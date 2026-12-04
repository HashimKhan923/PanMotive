<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Models\SeoTask;
use App\Models\SeoTrackedKeyword;
use App\Services\Seo\KeywordInsights;
use App\Services\Seo\RankTracker;
use App\Services\Seo\SearchConsole;
use App\Services\Seo\WeeklyTodo;
use Illuminate\Http\Request;

/** Admin → SEO → To-Do, Keywords and Rank tracker. */
class SeoWorkController extends Controller
{
    use AdminTools;

    public function todo(WeeklyTodo $todo)
    {
        return view('admin.seo.todo', [
            'tasks' => $todo->current(),
            'history' => WeeklyTodo::history(),
        ]);
    }

    public function done(Request $request, SeoTask $task)
    {
        abort_unless(\Illuminate\Support\Carbon::parse($task->week)->toDateString() === WeeklyTodo::week(), 403);
        $task->update($task->done_at
            ? ['done_at' => null, 'done_by' => null]
            : ['done_at' => now(), 'done_by' => $request->user()->id]);

        return back()->with('success', $task->done_at ? 'Nice, marked as done.' : 'Marked as not done.');
    }

    public function refreshTodo(WeeklyTodo $todo)
    {
        $todo->refresh();
        $this->audit('Picked new SEO jobs for this week');

        return back()->with('success', 'Fresh jobs picked. Finished ones stay on the list.');
    }

    public function keywords(Request $request, KeywordInsights $insights, SearchConsole $gsc)
    {
        $days = in_array((int) $request->integer('days', 28), [7, 28, 90], true) ? (int) $request->integer('days', 28) : 28;
        $site = $insights->siteSearches($days);
        $google = null;
        $error = null;
        if ($gsc->connected()) {
            try {
                $google = array_slice($gsc->report(28)['allQueries'] ?? [], 0, 50);
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $tracked = SeoTrackedKeyword::pluck('keyword')->flip();

        return view('admin.seo.keywords', [
            'days' => $days,
            'site' => $site,
            'top' => $insights->withBestPages($site['top']),
            'zero' => $insights->withBestPages($site['zero']),
            'noClick' => $insights->withBestPages($site['noClick']),
            'google' => $google !== null ? $insights->withBestPages($google, 'key') : null,
            'connected' => $gsc->connected(),
            'error' => $error,
            'tracked' => $tracked,
        ]);
    }

    public function ranks(RankTracker $tracker, SearchConsole $gsc)
    {
        $rows = $tracker->overview();
        $suggest = [];
        if ($gsc->connected()) {
            try {
                $tracked = $rows->pluck('keyword')->flip();
                $suggest = collect($gsc->report(28)['allQueries'] ?? [])
                    ->reject(fn ($q) => isset($tracked[$q['key']]))
                    ->sortByDesc(fn ($q) => $q['impressions'] * ($q['position'] <= 20 ? 2 : 1))
                    ->take(12)->values()->all();
            } catch (\Throwable) {
                $suggest = [];
            }
        }

        return view('admin.seo.ranks', [
            'rows' => $rows,
            'suggest' => $suggest,
            'connected' => $gsc->connected(),
            'limit' => SeoTrackedKeyword::LIMIT,
        ]);
    }

    public function track(Request $request, RankTracker $tracker, SearchConsole $gsc)
    {
        $data = $request->validate(['keyword' => 'required|string|min:2|max:120']);
        $keyword = \App\Models\SearchLog::normalise($data['keyword']);

        if (SeoTrackedKeyword::count() >= SeoTrackedKeyword::LIMIT) {
            return back()->withErrors(['keyword' => 'You are watching '.SeoTrackedKeyword::LIMIT.' searches already. Remove one first.']);
        }
        $kw = SeoTrackedKeyword::firstOrCreate(['keyword' => $keyword], ['added_by' => $request->user()->id]);
        $this->audit('Started tracking a Google search', null, ['keyword' => $keyword]);

        // Fill in the last month straight away, so the line isn't empty.
        if ($gsc->connected() && $kw->wasRecentlyCreated) {
            try {
                $tracker->fill($kw, now()->subDays(32)->startOfDay(), now()->subDays(3)->startOfDay());
            } catch (\Throwable) {
                // The daily update catches up.
            }
        }

        return redirect()->route('admin.seo.ranks')->with('success', 'Now tracking “'.$keyword.'”.');
    }

    public function untrack(SeoTrackedKeyword $keyword)
    {
        $keyword->delete();
        $this->audit('Stopped tracking a Google search', null, ['keyword' => $keyword->keyword]);

        return back()->with('success', 'Stopped tracking “'.$keyword->keyword.'”.');
    }
}
