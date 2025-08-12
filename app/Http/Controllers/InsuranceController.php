<?php

namespace App\Http\Controllers;

use App\Models\Insurance;
use App\Models\Onboarding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class InsuranceController extends Controller
{
    public function index()
    {
        try {
            $insurances = Insurance::all();
            return response()->json([
                'success' => true,
                'data' => $insurances
            ], 200);
        } catch (\Exception $e) {
            Log::error('Failed to fetch insurances:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch insurance records'
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $insurance = Insurance::findOrFail($id);
            return response()->json([
                'success' => true,
                'data' => $insurance
            ], 200);
        } catch (\Exception $e) {
            Log::error('Failed to fetch insurance:', ['id' => $id, 'error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Insurance record not found'
            ], 404);
        }
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'insurance_provider' => 'required|string|max:255',
            'policy_number' => 'required|string|max:255|unique:insurance,policy_number',
            'claim_amount' => 'nullable|numeric|min:0',
            'onboarding_id' => 'nullable|exists:onboardings,id',
            'user_id' => 'required|exists:users,id',
            'approval_document' => 'nullable|file|mimes:pdf,jpg,png|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $data = $request->only([
                'insurance_provider',
                'policy_number',
                'claim_amount',
                'onboarding_id',
                'user_id'
            ]);
            $data['is_approved'] = 'pending';

            if ($request->hasFile('approval_document')) {
                $file = $request->file('approval_document');
                $fileName = time() . '_' . $file->getClientOriginalName();
                $filePath = $file->storeAs('insurance_docs', $fileName, 'public');
                $data['approval_document_path'] = $filePath;
                $data['approval_document_name'] = $file->getClientOriginalName();
            }

            $insurance = Insurance::create($data);

            return response()->json([
                'success' => true,
                'data' => $insurance
            ], 201);
        } catch (\Exception $e) {
            Log::error('Insurance creation error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create insurance record'
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $insurance = Insurance::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'insurance_provider' => 'required|string|max:255',
            'policy_number' => 'required|string|max:255|unique:insurance,policy_number,' . $id,
            'claim_amount' => 'nullable|numeric|min:0',
            'onboarding_id' => 'nullable|exists:onboardings,id',
            'user_id' => 'required|exists:users,id',
            'is_approved' => 'required|string|in:approved,pending',
            'payment_date' => 'nullable|date',
            'approval_document' => 'nullable|file|mimes:pdf,jpg,png|max:10240',
        ]);

        if ($validator->fails()) {
            Log::error('Validation errors:', ['errors' => $validator->errors(), 'input' => $request->all()]);
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $data = $request->only([
                'insurance_provider',
                'policy_number',
                'claim_amount',
                'onboarding_id',
                'user_id',
                'is_approved',
                'payment_date'
            ]);

            if ($request->hasFile('approval_document')) {
                if ($insurance->approval_document_path) {
                    Storage::disk('public')->delete($insurance->approval_document_path);
                }

                $file = $request->file('approval_document');
                $fileName = time() . '_' . $file->getClientOriginalName();
                $path = $file->storeAs('insurance_docs', $fileName, 'public');
                
                $data['approval_document_path'] = $path;
                $data['approval_document_name'] = $file->getClientOriginalName();
            }

            // Update the insurance record
            $insurance->update($data);

            // If onboarding_id exists, update the onboarding payment_status to match is_approved
            if (!empty($data['onboarding_id'])) {
                $onboarding = Onboarding::find($data['onboarding_id']);
                if ($onboarding) {
                    $onboarding->update(['payment_status' => $data['is_approved']]);
                    Log::info('Onboarding payment_status updated:', [
                        'onboarding_id' => $data['onboarding_id'],
                        'payment_status' => $data['is_approved']
                    ]);
                } else {
                    Log::warning('Onboarding record not found for update:', ['onboarding_id' => $data['onboarding_id']]);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $insurance
            ], 200);
        } catch (\Exception $e) {
            Log::error('Insurance update error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update insurance: ' . $e->getMessage()
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $insurance = Insurance::findOrFail($id);
            if ($insurance->approval_document_path) {
                Storage::disk('public')->delete($insurance->approval_document_path);
            }
            $insurance->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'Insurance record deleted successfully'
            ], 200);
        } catch (\Exception $e) {
            Log::error('Insurance deletion error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete insurance record'
            ], 500);
        }
    }

    public function approve($id)
    {
        try {
            $insurance = Insurance::findOrFail($id);
            $insurance->update(['is_approved' => 'approved']);
            
            return response()->json([
                'success' => true,
                'data' => $insurance
            ], 200);
        } catch (\Exception $e) {
            Log::error('Insurance approval error:', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve insurance'
            ], 500);
        }
    }
}