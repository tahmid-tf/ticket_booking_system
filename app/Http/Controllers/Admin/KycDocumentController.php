<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams a KYC document from the private disk to platform reviewers.
 */
class KycDocumentController extends Controller
{
    /**
     * Limit downloads to known verification documents and log which reviewer opened each
     * one.
     */
    public function __invoke(Request $request, Organization $organization, string $document): Response
    {
        Gate::authorize('reviewKyc', $organization);
        abort_unless(in_array($document, Organization::KYC_DOCUMENTS, true), 404);

        $media = $organization->getFirstMedia("kyc_{$document}");
        abort_if($media === null, 404);

        activity('kyc')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['document' => $document])->log('kyc_document_viewed');

        return $media->toInlineResponse($request);
    }
}
