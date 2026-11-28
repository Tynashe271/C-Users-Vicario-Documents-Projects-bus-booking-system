<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lets platform compliance staff see the bus documents operators upload (insurance, permits, …)
 * and open the file before approving it. A bus can only run trips once its insurance and permit
 * are approved, so this queue is what unblocks a new operator.
 */
class BusDocumentReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeReviewer($request);
        $validated = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])]]);

        $documents = BusDocument::query()
            ->where('status', $validated['status'] ?? 'pending')
            ->with(['bus:id,company_id,registration_number,model', 'bus.company:id,name'])
            ->oldest()
            ->paginate(50, ['id', 'bus_id', 'company_id', 'document_type', 'code', 'issued_on', 'expires_on', 'status', 'rejection_reason', 'verified_at', 'created_at']);

        return response()->json($documents);
    }

    public function file(Request $request, BusDocument $document): StreamedResponse
    {
        $this->authorizeReviewer($request);
        abort_unless($document->file_path && Storage::disk('local')->exists($document->file_path), 404, 'The uploaded file is missing.');

        return Storage::disk('local')->download($document->file_path, str($document->document_type)->slug().'-'.$document->id.'.'.pathinfo($document->file_path, PATHINFO_EXTENSION));
    }

    private function authorizeReviewer(Request $request): void
    {
        abort_unless($request->user()->can('companies.manage') && in_array($request->user()->role, config('platform.platform_roles'), true), 403);
    }
}
