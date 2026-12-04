<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Models\SeoReport;
use App\Services\Seo\MonthlyReport;
use App\Support\PlatformSettings;
use App\Support\Seo\SeoSchool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Admin → SEO → School (lessons) and Reports (the Monthly SEO Report). */
class SeoLearnController extends Controller
{
    use AdminTools;

    public function school(Request $request)
    {
        return view('admin.seo.school', [
            'lessons' => SeoSchool::lessons(),
            'done' => $this->doneLessons($request),
        ]);
    }

    public function lesson(Request $request, string $lesson)
    {
        $lessons = SeoSchool::lessons();
        abort_unless(isset($lessons[$lesson]), 404);
        $keys = array_keys($lessons);
        $i = array_search($lesson, $keys, true);

        return view('admin.seo.lesson', [
            'key' => $lesson,
            'lesson' => $lessons[$lesson],
            'number' => $i + 1,
            'total' => count($keys),
            'prev' => $keys[$i - 1] ?? null,
            'next' => $keys[$i + 1] ?? null,
            'lessons' => $lessons,
            'isDone' => in_array($lesson, $this->doneLessons($request), true),
        ]);
    }

    public function lessonDone(Request $request, string $lesson)
    {
        $lessons = SeoSchool::lessons();
        abort_unless(isset($lessons[$lesson]), 404);
        $q = DB::table('seo_lessons_done')->where('user_id', $request->user()->id)->where('lesson', $lesson);

        if ($q->exists()) {
            $q->delete();
            $message = 'Marked as not finished.';
        } else {
            DB::table('seo_lessons_done')->insert(['user_id' => $request->user()->id, 'lesson' => $lesson, 'created_at' => now()]);
            $message = 'Lesson finished.';
        }
        $keys = array_keys($lessons);
        $next = $keys[array_search($lesson, $keys, true) + 1] ?? null;

        return redirect()->to($next && $message === 'Lesson finished.' ? route('admin.seo.school.lesson', $next) : route('admin.seo.school.lesson', $lesson))->with('success', $message);
    }

    private function doneLessons(Request $request): array
    {
        return DB::table('seo_lessons_done')->where('user_id', $request->user()->id)->pluck('lesson')->all();
    }

    // ---------------------------------------------------------------- Monthly Report

    public function reports()
    {
        return view('admin.seo.reports', [
            'reports' => SeoReport::orderByDesc('month')->get(),
            'email' => (string) config('seo.report_email'),
            'lastMonth' => now()->subMonthNoOverflow()->format('Y-m'),
        ]);
    }

    public function report(string $month)
    {
        $report = SeoReport::where('month', $month)->firstOrFail();

        return view('admin.seo.report', ['report' => $report, 'd' => $report->data]);
    }

    public function buildReport(Request $request, MonthlyReport $builder)
    {
        $which = $request->validate(['which' => 'required|in:last,current'])['which'];
        $month = $which === 'current' ? now() : now()->subMonthNoOverflow();
        $report = $builder->build($month);
        $this->audit('Built the SEO report for '.$report->data['month']);

        return redirect()->route('admin.seo.reports.show', $report->month)->with('success', 'Report ready.');
    }

    public function reportEmail(Request $request)
    {
        $data = $request->validate(['report_email' => 'nullable|email|max:120']);
        $changes = PlatformSettings::save(['seo.report_email' => trim((string) ($data['report_email'] ?? ''))], $request->user()->id);
        foreach ($changes as $key => $change) {
            $this->audit('Changed SEO setting: Monthly report email', null, $change + ['key' => $key]);
        }

        return back()->with('success', filled($data['report_email'] ?? '') ? 'The report will be emailed on the 3rd of each month.' : 'Monthly report emails turned off.');
    }
}
