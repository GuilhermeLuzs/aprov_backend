<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as Status;

class QrCodeController extends Controller
{
    public function resolve(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:'.Item::QR_TOKEN_LENGTH, 'alpha_num:ascii'],
        ], [
            'token.*' => 'Este QR code não é de um item da APROV.',
        ]);

        $item = Item::query()->onSale()->where('qr_token', $data['token'])->first();

        if (! $item) {
            return $this->sendError('Este QR code não é de um item da APROV, ou o item saiu do catálogo.', [], Status::HTTP_NOT_FOUND);
        }

        return $this->sendResponse([
            'itemId' => $item->id,
            'title' => $item->title,
        ]);
    }
}
