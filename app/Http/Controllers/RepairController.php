<?php

namespace App\Http\Controllers;

use App\Models\Repair;
use App\Models\RepairPart;
use App\Models\ServiceRequest;
use App\Models\Part;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RepairController extends Controller
{
    public function index()
    {
        $repairs = Repair::with('serviceRequest.user')->latest()->get();
        return view('repairs.index', compact('repairs'));
    }

    public function create(ServiceRequest $serviceRequest)
    {
        $serviceRequest->load('user', 'vehicle');
        $parts = Part::all();
        return view('repairs.create', compact('serviceRequest', 'parts'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'service_request_id' => ['required', 'exists:service_requests,id'],
            'work_done'          => ['required', 'string'],
            'seal_number'        => ['nullable', 'string'],
            'parts'              => ['nullable', 'array'],
        ]);

        // Popravka, potrosnja delova i promena statusa su jedna celina:
        // ako bilo koji korak ne uspe, ništa se ne upisuje.
        DB::transaction(function () use ($request) {
            $serviceRequest = ServiceRequest::lockForUpdate()->findOrFail($request->service_request_id);

            if ($serviceRequest->status !== 'zavrsena_dijagnostika') {
                throw ValidationException::withMessages([
                    'service_request_id' => 'Popravka se može upisati samo za zahtev sa završenom dijagnostikom.',
                ]);
            }

            $repair = Repair::create([
                'service_request_id' => $serviceRequest->id,
                'work_done'          => $request->work_done,
                'seal_number'        => $request->seal_number,
            ]);

            foreach ($request->input('parts', []) as $partId => $data) {
                if (empty($data['selected'])) {
                    continue;
                }

                $quantity = (int) ($data['quantity'] ?? 0);

                if ($quantity < 1) {
                    throw ValidationException::withMessages([
                        "parts.$partId.quantity" => 'Količina mora biti najmanje 1.',
                    ]);
                }

                $part = Part::lockForUpdate()->find($partId);

                if (! $part) {
                    throw ValidationException::withMessages([
                        "parts.$partId.selected" => 'Izabrani deo ne postoji.',
                    ]);
                }

                if ($part->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        "parts.$partId.quantity" => "Nedovoljno na stanju: {$part->name} (na stanju {$part->quantity}, traženo {$quantity}).",
                    ]);
                }

                RepairPart::create([
                    'repair_id'     => $repair->id,
                    'part_id'       => $part->id,
                    'quantity_used' => $quantity,
                ]);

                $part->decrement('quantity', $quantity);
            }

            $serviceRequest->update(['status' => 'zavrseno']);
        });

        return redirect()->route('repairs.index')->with('success', 'Popravka je uspešno završena.');
    }

    public function show(Repair $repair)
    {
        $repair->load('serviceRequest.user', 'serviceRequest.vehicle', 'repairParts.part');
        return view('repairs.show', compact('repair'));
    }
}