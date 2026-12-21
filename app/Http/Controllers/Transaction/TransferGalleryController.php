<?php

namespace App\Http\Controllers\Transaction;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\TransferGalleryRequest;
use App\Http\Requests\Transaction\UpdateTransferCheckRequest;
use App\Models\Transaction;
use App\Services\TransferGalleryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class TransferGalleryController extends Controller
{
    public function __construct(
        protected TransferGalleryService $transferGalleryService
    ) {}

    public function index(TransferGalleryRequest $request): Response
    {
        return Inertia::render(
            'Transaction/TransferGallery',
            $this->transferGalleryService->getGallery($request->validated())
        );
    }

    public function data(TransferGalleryRequest $request): JsonResponse
    {
        return response()
            ->json($this->transferGalleryService->getGallery($request->validated()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function updateCheck(
        UpdateTransferCheckRequest $request,
        Transaction $transaction
    ): RedirectResponse {
        $data = $request->validated();

        $this->transferGalleryService->updateCheck(
            $transaction->id,
            $request->boolean('checked'),
            $data['review_token'],
            $request->user()->id
        );

        return redirect()->route(
            'transfer-gallery.index',
            Arr::only($data, ['start_date', 'end_date', 'date', 'folder', 'status', 'page']),
            303
        );
    }
}
