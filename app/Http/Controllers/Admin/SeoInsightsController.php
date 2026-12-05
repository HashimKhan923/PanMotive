<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AdminTools;
use App\Http\Controllers\Controller;
use App\Models\SeoHealthRun;
use App\Services\Seo\SearchConsole;
use App\Services\Seo\SearchConsoleException;
use App\Support\PlatformSettings;
use App\Support\Seo\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Admin → SEO → Dashboard (Google's numbers in plain English, from Search Console) and
 * Admin → SEO → Site health (the weekly check-up of the shop).
 */
class SeoInsightsController extends Controller
{
    use AdminTools;

    public function dashboard(Request $request, SearchConsole $gsc)
    {
        $days = (int) $request->integer('days', 28);
        $days = array_key_exists($days, SearchConsole::RANGES) ? $days : 28;
        $report = $sites = $sitemaps = null;
        $error = null;

        try {
            if ($gsc->connected()) {
                $report = $gsc->report($days);
                $sitemaps = Cache::remember('seo.gsc.sitemaps.'.Cache::get('seo.gsc.generation', 0), now()->addHours(6), fn () => $gsc->sitemaps());
            } elseif ($gsc->hasKey()) {
                $sites = $gsc->sites();
            }
        } catch (SearchConsoleException $e) {
            $error = $e->getMessage();
        }

        return view('admin.seo.dashboard', [
            'gsc' => $gsc,
            'days' => $days,
            'report' => $report,
            'sites' => $sites,
            'sitemaps' => $sitemaps,
            'error' => $error,
            'health' => SeoHealthRun::where('status', 'done')->latest('id')->first(),
            'siteUrl' => Seo::siteUrl(),
        ]);
    }

    /** The robot's key file: checked, stored encrypted, never shown again. */
    public function key(Request $request, SearchConsole $gsc)
    {
        // The admin page sends the file base64-encoded (key_b64) so Cloudflare's firewall doesn't block a raw
        // private key in transit; a plain file upload (key_file) still works too.
        $request->validate([
            'key_b64' => 'required_without:key_file|nullable|string|max:30000',
            'key_file' => 'required_without:key_b64|nullable|file|max:20',
        ]);
        $json = $request->filled('key_b64')
            ? (string) base64_decode((string) $request->input('key_b64'), true)
            : (string) file_get_contents($request->file('key_file')->getRealPath());

        try {
            $key = SearchConsole::parseKey($json);
        } catch (SearchConsoleException $e) {
            return back()->withErrors(['key_file' => $e->getMessage()]);
        }

        $gsc->saveKey($key);
        PlatformSettings::save(['seo.gsc_property' => ''], $request->user()->id);
        $this->audit('Connected a Google Search Console robot', null, ['robot' => $key['client_email']]);

        // One property → pick it straight away.
        try {
            $sites = $gsc->sites();
            if (count($sites) === 1) {
                return $this->useProperty($request, $sites[0]);
            }
        } catch (SearchConsoleException) {
            // The robot is usually not added in Search Console yet; the page explains the next step.
        }

        return redirect()->route('admin.seo.dashboard')->with('success', 'Robot key saved. Now add the robot to Search Console (step 5).');
    }

    public function property(Request $request, SearchConsole $gsc)
    {
        $data = $request->validate(['property' => 'required|string|max:200']);

        try {
            $sites = $gsc->sites();
        } catch (SearchConsoleException $e) {
            return back()->withErrors(['property' => $e->getMessage()]);
        }
        if (! in_array($data['property'], $sites, true)) {
            return back()->withErrors(['property' => 'The robot cannot see that property. Add the robot to it in Search Console first.']);
        }

        return $this->useProperty($request, $data['property']);
    }

    private function useProperty(Request $request, string $property)
    {
        PlatformSettings::save(['seo.gsc_property' => $property, 'seo.wizard.gsc_verified' => '1'], $request->user()->id);
        app(SearchConsole::class)->clearCache();
        $this->audit('Connected Google Search Console', null, ['property' => $property]);

        return redirect()->route('admin.seo.dashboard')->with('success', 'Connected to Google Search Console. Google is 2–3 days behind, so a brand-new site shows its first numbers after a few days.');
    }

    public function disconnect(Request $request, SearchConsole $gsc)
    {
        $gsc->forget();
        PlatformSettings::save(['seo.gsc_property' => ''], $request->user()->id);
        $this->audit('Disconnected Google Search Console');

        return redirect()->route('admin.seo.dashboard')->with('success', 'Disconnected. The robot key was deleted from Panmotive.');
    }

    public function refresh(SearchConsole $gsc)
    {
        $gsc->clearCache();

        return back()->with('success', 'Fresh numbers loaded from Google.');
    }

    public function sitemap(Request $request, SearchConsole $gsc)
    {
        try {
            $gsc->submitSitemap(Seo::siteUrl().'/sitemap.xml');
        } catch (SearchConsoleException $e) {
            return back()->withErrors(['sitemap' => $e->getMessage()]);
        }
        PlatformSettings::save(['seo.wizard.sitemap_submitted' => '1'], $request->user()->id);
        $this->audit('Sent the sitemap to Google');

        return back()->with('success', 'Sitemap sent to Google. Google reads it within a day or two.');
    }

    // ---------------------------------------------------------------- Site Health

    public function health()
    {
        $runs = SeoHealthRun::latest('id')->take(12)->get();

        return view('admin.seo.health', [
            'latest' => $runs->firstWhere('status', 'done'),
            'pending' => $runs->first(fn ($r) => $r->status === 'queued' || $r->isRunning()),
            'failed' => $runs->first()?->status === 'failed' ? $runs->first() : null,
            'history' => $runs->where('status', 'done')->reverse()->values(),
        ]);
    }

    public function runHealth(Request $request)
    {
        $busy = SeoHealthRun::whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subMinutes(30))->exists();
        if (! $busy) {
            SeoHealthRun::create(['status' => 'queued', 'started_by' => $request->user()->id]);
            $this->audit('Started a Site Health check');
        }

        return redirect()->route('admin.seo.health')->with('success', $busy ? 'A check is already running.' : 'Check started. It takes a few minutes; this page updates by itself.');
    }
}
