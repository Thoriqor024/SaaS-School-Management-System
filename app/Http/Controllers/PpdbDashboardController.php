<?php

namespace App\Http\Controllers;

use App\Support\OptionLists;
use App\Support\PpdbReportData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PpdbDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Ppdb/Dashboard', [
            ...PpdbReportData::build($user, $request->input('school_id'), $request->input('import_id')),
            'ppdbSchools' => OptionLists::schools($user),
            'filters' => $request->only(['school_id', 'import_id']),
        ]);
    }
}
