<?php

namespace App\Http\Controllers;

use App\Http\Requests\ItemStatusRequest;
use App\Models\Coupon;
use App\Models\CouponCode;
use App\Models\CouponRedemption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as Status;

class PanelCouponController extends Controller
{
    private const MAX_CODES = 1000;

    public function index(Request $request): JsonResponse
    {
        $coupons = $request->user()->company->coupons()
            ->with('codes')
            ->withCount(['redemptions as delivered_count' => fn ($redemptions) => $redemptions->where('status', CouponRedemption::STATUS_DELIVERED)])
            ->latest('id')
            ->get();

        return $this->sendResponse($coupons->map(fn (Coupon $coupon) => $this->coupon($coupon))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $fromStore = $request->input('source') === Coupon::SOURCE_STORE;
        $data = $request->validate([
            'source' => ['required', Rule::in([Coupon::SOURCE_CODES, Coupon::SOURCE_STORE])],
            'title' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:300'],
            'coinCost' => ['required', 'integer', 'min:1', 'max:1000000'],
            'validUntil' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            ...($fromStore ? $this->discountRules($request) : $this->codeRules()),
        ], $this->messages());

        $company = $request->user()->company;

        if ($fromStore && ! $company->coin?->isStoreReady()) {
            return $this->sendError('Conecte e teste sua loja virtual antes de criar cupons gerados por ela.', [], Status::HTTP_CONFLICT);
        }

        $coupon = DB::transaction(function () use ($company, $data, $fromStore) {
            $coupon = $company->coupons()->create([
                'source' => $data['source'],
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'discount_type' => $fromStore ? $data['discountType'] : null,
                'discount_value' => $fromStore ? $data['discountValue'] : null,
                'coin_cost' => $data['coinCost'],
                'valid_until' => $data['validUntil'],
            ]);

            if (! $fromStore) {
                $coupon->codes()->createMany(array_map(fn (string $code) => ['code' => $code], array_unique($data['codes'])));
            }

            return $coupon;
        });

        return $this->sendResponse($this->coupon($coupon->load('codes')), 'Cupom criado.', Status::HTTP_CREATED);
    }

    public function status(ItemStatusRequest $request, Coupon $panelCoupon): JsonResponse
    {
        $panelCoupon->update(['is_active' => $request->boolean('active')]);

        return $this->sendResponse(
            $this->coupon($panelCoupon->load('codes')),
            $panelCoupon->is_active ? 'Cupom ativado. Já aparece no app.' : 'Cupom inativado. Saiu do app, e quem já resgatou continua com o código.',
        );
    }

    public function addCodes(Request $request, Coupon $panelCoupon): JsonResponse
    {
        abort_if($panelCoupon->isFromStore(), Status::HTTP_CONFLICT, 'Este cupom é gerado pela sua loja e não usa lista de códigos.');
        $data = $request->validate($this->codeRules($panelCoupon), $this->messages());
        $panelCoupon->codes()->createMany(array_map(fn (string $code) => ['code' => $code], array_unique($data['codes'])));

        return $this->sendResponse($this->coupon($panelCoupon->load('codes')), 'Códigos adicionados.');
    }

    public function removeCode(Coupon $panelCoupon, int $code): JsonResponse
    {
        $deleted = $panelCoupon->codes()->whereKey($code)->whereNull('coupon_redemption_id')->delete();
        abort_unless($deleted, Status::HTTP_NOT_FOUND, 'Código não encontrado ou já entregue.');

        return $this->sendResponse($this->coupon($panelCoupon->load('codes')), 'Código removido.');
    }

    public function destroy(Coupon $panelCoupon): JsonResponse
    {
        $panelCoupon->delete();

        return $this->sendResponse(null, 'Cupom removido. Quem já resgatou continua com o código.');
    }

    private function codeRules(?Coupon $coupon = null): array
    {
        return [
            'codes' => ['required', 'array', 'min:1', 'max:'.self::MAX_CODES],
            'codes.*' => [
                'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('coupon_codes', 'code')->where('coupon_id', $coupon?->id ?? 0),
            ],
        ];
    }

    private function discountRules(Request $request): array
    {
        $max = $request->input('discountType') === Coupon::DISCOUNT_PERCENT ? 100 : 100000;

        return [
            'discountType' => ['required', Rule::in([Coupon::DISCOUNT_PERCENT, Coupon::DISCOUNT_FIXED])],
            'discountValue' => ['required', 'numeric', 'min:0.01', 'max:'.$max, 'decimal:0,2'],
        ];
    }

    private function messages(): array
    {
        return [
            'source.*' => 'Escolha de onde vêm os códigos do cupom.',
            'discountType.*' => 'Escolha se o desconto é em porcentagem ou em reais.',
            'discountValue.max' => 'O desconto em porcentagem vai até 100.',
            'discountValue.*' => 'Informe o valor do desconto, maior que zero e com até 2 casas decimais.',
            'title.required' => 'Dê um título ao cupom.',
            'title.max' => 'Use até 60 caracteres.',
            'description.max' => 'Use até 300 caracteres.',
            'coinCost.*' => 'Informe quantas moedas o cupom custa, 1 ou mais.',
            'validUntil.after_or_equal' => 'A validade não pode ser no passado.',
            'validUntil.*' => 'Informe a validade.',
            'codes.required' => 'Adicione pelo menos um código.',
            'codes.min' => 'Adicione pelo menos um código.',
            'codes.max' => 'Envie até '.self::MAX_CODES.' códigos de uma vez.',
            'codes.*.unique' => 'O código :input já está neste cupom.',
            'codes.*' => 'Código inválido: use de 3 a 60 letras, números, hífen ou sublinhado.',
        ];
    }

    private function coupon(Coupon $coupon): array
    {
        return [
            'id' => $coupon->id,
            'active' => $coupon->is_active ?? true,
            'source' => $coupon->source,
            'title' => $coupon->title,
            'description' => $coupon->description,
            'discountType' => $coupon->discount_type,
            'discountValue' => $coupon->discount_value === null ? null : (float) $coupon->discount_value,
            'deliveredCount' => (int) ($coupon->delivered_count ?? 0),
            'coinCost' => $coupon->coin_cost,
            'validUntil' => $coupon->valid_until->toDateString(),
            'codes' => $coupon->codes->map(fn (CouponCode $code) => [
                'id' => $code->id,
                'code' => $code->code,
                'deliveredAt' => $code->delivered_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
