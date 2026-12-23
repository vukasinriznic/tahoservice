<?php

namespace App\Http\Controllers;

use App\Models\Diagnostic;
use App\Models\ServiceRequest;
use App\Models\Part;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiagnosticController extends Controller
{
    public function index()
    {
        $diagnostics = Diagnostic::with('serviceRequest.user', 'serviceRequest.vehicle')
            ->whereHas('serviceRequest', function($query) {
                $query->where('status', 'zavrsena_dijagnostika');
            })
            ->latest()
            ->get();

        return view('diagnostics.index', compact('diagnostics'));
    }

    public function create(ServiceRequest $serviceRequest)
    {
        $serviceRequest->load('user');
        $parts = Part::all();
        return view('diagnostics.create', compact('serviceRequest', 'parts'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'service_request_id'  => ['required', 'exists:service_requests,id'],
            'problem_description' => ['required', 'string'],
            'diagnostic_results'  => ['required', 'string'],
            'recommended_work'    => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($request) {
            $serviceRequest = ServiceRequest::lockForUpdate()->findOrFail($request->service_request_id);

            // A diagnostic may only be recorded for a freshly booked request.
            if ($serviceRequest->status !== 'zakazano') {
                throw ValidationException::withMessages([
                    'service_request_id' => 'Dijagnostika se može upisati samo za zahtev u statusu "zakazano".',
                ]);
            }

            Diagnostic::create([
                'service_request_id'  => $serviceRequest->id,
                'problem_description' => $request->problem_description,
                'diagnostic_results'  => $request->diagnostic_results,
                'recommended_work'    => $request->recommended_work,
            ]);

            $serviceRequest->update([
                'status'      => 'zavrsena_dijagnostika',
                'serviser_id' => auth()->id(),
            ]);
        });

        return redirect()->route('diagnostics.index')->with('success', 'Dijagnostika je uspešno sačuvana.');
    }
}