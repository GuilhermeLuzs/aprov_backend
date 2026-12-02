<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerBadge;
use App\Services\BadgeAwarder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response as Status;

class BadgeController extends Controller
{
    public function __construct(private readonly BadgeAwarder $badges) {}

    public function index(Request $request): JsonResponse
    {
        return $this->sendResponse($this->badges->collection($this->viewerCustomer($request)));
    }

    public function feature(Request $request, int $badge): JsonResponse
    {
        $featured = $request->validate(['featured' => ['required', 'boolean']])['featured'];
        $customer = $this->viewerCustomer($request);

        $error = DB::transaction(function () use ($customer, $badge, $featured) {
            Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $row = CustomerBadge::query()->held()->where('customer_id', $customer->id)->find($badge);

            if (! $row) {
                return [Status::HTTP_NOT_FOUND, 'Você ainda não tem esta badge.'];
            }

            $taken = CustomerBadge::query()->held()->where('customer_id', $customer->id)->where('is_featured', true)->whereKeyNot($row->id)->count();
            if ($featured && $taken >= CustomerBadge::MAX_FEATURED) {
                return [Status::HTTP_CONFLICT, 'Você já tem 3 badges em destaque. Tire uma para destacar esta.'];
            }

            $row->update(['is_featured' => $featured]);

            return null;
        });

        if ($error) {
            return $this->sendError($error[1], [], $error[0]);
        }

        return $this->sendResponse($this->badges->collection($customer), $featured ? 'Badge em destaque no perfil.' : 'Badge fora do destaque.');
    }
}
