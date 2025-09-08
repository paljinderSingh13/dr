<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PatientDetail;
class PatientDetailController extends Controller
{

    public function show($appointment_id)
    {
        $patient = PatientDetail::where('appointment_id', $appointment_id)->first();

        return response()->json([
            'message' => $patient ? 'Patient details fetched successfully' : 'No patient found',
            'data' => $patient
        ]);
    }

    public function update(Request $request, PatientDetail $patient)
    {
        $validated = $request->validate([
            'age'              => 'nullable|integer|min:0|max:150',
            'gender'           => 'nullable|in:Male,Female,Other',
            'weight'           => 'nullable|numeric|min:0',
            'bp'               => 'nullable|string|max:10',
            'fever'            => 'nullable|string|max:10',
            'selectedSymptoms' => 'nullable|array',
        ]);

        $patient->update([
            'age'             => $request->age,
            'gender'          => $request->gender,
            'weight'          => $request->weight,
            'bp'              => $request->bp,
            'fever'           => $request->fever,
            'additional_info' => $request->selectedSymptoms,
        ]);

        // return response()->json([
        //     'message' => 'Patient details updated successfully.',
        //     'data' => $patient
        // ]);
        return redirect()->back()->with('success', 'Patient details updated successfully.');
    }
    //
    public function store(Request $request)
    {


        // Save the data
        $patient = new PatientDetail();
        $patient->appointment_id  = $request['appointment_id'];
        $patient->age             = $request['age'] ?? null;
        $patient->gender          = $request['gender'] ?? null;
        $patient->weight          = $request['weight'] ?? null;
        $patient->bp              = $request['bp'] ?? null;
        $patient->fever           = $request['fever'] ?? null;
        $patient->additional_info = $request['selectedSymptoms'] ?? null;
        $patient->save();

       return redirect()->back()->with('success', 'Patient details saved successfully.');
    }
}
