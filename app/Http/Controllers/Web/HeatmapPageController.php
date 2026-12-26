<?php

namespace App\Http\Controllers\Web;

use App\Enums\ReportCategory;
use App\Http\Controllers\Controller;
use App\Support\Bangladesh;
use Illuminate\View\View;

class HeatmapPageController extends Controller
{
    public function index(): View
    {
        $maptilerEnabled = (bool) config('maptiler.enabled', false);
        $publicKey = trim((string) config('maptiler.public_key', ''));
        $style = (string) config('maptiler.style', 'streets-v2');
        if (! in_array($style, config('maptiler.allowed_styles', ['streets-v2']), true)) {
            $style = 'streets-v2';
        }

        $tileUrl = ($maptilerEnabled && $publicKey !== '')
            ? "https://api.maptiler.com/maps/{$style}/256/{z}/{x}/{y}.png?key={$publicKey}"
            : null;

        $divisions = [];
        foreach (Bangladesh::divisions() as $division) {
            $divisions[$division] = __("trust.division_names.{$division}");
        }

        $districtsByDivision = [];
        foreach (config('bangladesh.divisions', []) as $division => $list) {
            $districtsByDivision[$division] = [];
            foreach ($list as $district) {
                $districtsByDivision[$division][$district] = __("trust.district_names.{$district}");
            }
        }

        $categories = [];
        foreach (ReportCategory::cases() as $category) {
            $categories[$category->value] = $category->label();
        }

        return view('heatmap.index', [
            'divisions' => $divisions,
            'districtsByDivision' => $districtsByDivision,
            'categories' => $categories,
            'config' => [
                'endpoint' => route('api.v1.public.heatmap.incidents'),
                'maptiler_enabled' => $tileUrl !== null,
                'tile_url' => $tileUrl,
                'attribution' => config('maptiler.attribution'),
                'viewport' => config('maptiler.viewport'),
                'divisions' => $divisions,
                'districts_by_division' => $districtsByDivision,
                'categories' => $categories,
                'messages' => __('heatmap.js'),
            ],
        ]);
    }
}
