<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelItemQrCodeController extends Controller
{
    public function show(Item $panelItem): JsonResponse
    {
        return $this->sendResponse($this->qrCode($panelItem));
    }

    public function update(Request $request, Item $panelItem): JsonResponse
    {
        $data = $request->validate(['requiresQr' => ['required', 'boolean']]);

        $panelItem->update(['requires_qr' => $data['requiresQr']]);

        return $this->sendResponse(
            $this->qrCode($panelItem),
            $panelItem->requires_qr ? 'Agora só dá para avaliar este item lendo o QR code.' : 'O QR code deixou de ser obrigatório para avaliar este item.',
        );
    }

    public function regenerate(Item $panelItem): JsonResponse
    {
        $panelItem->regenerateQrToken();

        return $this->sendResponse($this->qrCode($panelItem), 'QR code novo gerado. O anterior parou de funcionar.');
    }

    private function qrCode(Item $item): array
    {
        return [
            'itemId' => $item->id,
            'title' => $item->title,
            'link' => rtrim(config('aprov.qr_link_base'), '/').'/'.$item->qr_token,
            'requiresQr' => $item->requires_qr,
            'verifiedReviews' => $item->reviews()->whereNotNull('verified_at')->count(),
        ];
    }
}
