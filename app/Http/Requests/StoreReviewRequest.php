<?php

namespace App\Http\Requests;

use App\Enums\ItemKind;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Review;
use App\Support\TagRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'itemId' => ['required', 'integer', fn (string $attribute, mixed $value, \Closure $fail) => Item::query()->onSale()->whereKey((int) $value)->exists() || $fail('Item não encontrado.')],
            'deliveryRating' => ['required', 'integer', 'between:1,5'],
            'qualityRating' => ['required', 'integer', 'between:1,5'],
            'conformityRating' => ['required', 'integer', 'between:1,5'],
            'valueRating' => ['required', 'integer', 'between:1,5'],
            'tagIds' => ['required', 'array', 'min:1'],
            'tagIds.*' => ['integer', 'distinct', 'exists:tags,id'],
            'comment' => ['required', 'string', 'max:1000'],
            'wouldBuyAgain' => ['required', 'boolean'],
            'media' => ['nullable', 'array', 'max:6'],
            'media.*' => ['file', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'max:51200'],
            'mediaConsent' => ['nullable', 'boolean'],
            'qrToken' => ['nullable', 'string', 'max:'.Item::QR_TOKEN_LENGTH],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $item = Item::query()->find((int) $this->input('itemId'));
                $customer = $this->user()?->customer;

                if ($customer && $item) {
                    $this->checkAntifraud($validator, $customer, $item);
                }

                TagRules::check($validator, $item, array_map('intval', (array) $this->input('tagIds', [])));
                if ($item?->kind === ItemKind::Product && count($this->file('media', [])) === 0) {
                    $validator->errors()->add('media', 'Avaliação de produto precisa de pelo menos uma foto ou vídeo.');
                }
            },
        ];
    }

    public function verifiedByQr(): bool
    {
        return (bool) Item::query()->find((int) $this->validated('itemId'))?->matchesQrToken($this->validated('qrToken'));
    }

    private function checkAntifraud(Validator $validator, Customer $customer, Item $item): void
    {
        if ($customer->isReviewBlocked()) {
            $validator->errors()->add('itemId', 'Sua conta está sem poder avaliar até '.$customer->review_blocked_until->timezone(config('aprov.panel_timezone'))->format('d/m').', por causa de denúncias procedentes.');

            return;
        }

        if (Review::customerReviewedBefore($customer->id, $item->id)) {
            $validator->errors()->add('itemId', 'Você já avaliou este item. Edite a sua avaliação.');

            return;
        }

        $limit = (int) config('aprov.antifraud.daily_review_limit');
        $startOfDay = now(config('aprov.panel_timezone'))->startOfDay()->utc();

        if (Review::withTrashed()->where('customer_id', $customer->id)->where('created_at', '>=', $startOfDay)->count() >= $limit) {
            $validator->errors()->add('itemId', "Você chegou ao limite de {$limit} avaliações hoje. Volte amanhã.");

            return;
        }

        if ($item->requires_qr && ! $item->matchesQrToken($this->input('qrToken'))) {
            $validator->errors()->add('qrToken', 'Este item pede a leitura do QR code. Escaneie o código da empresa para avaliar.');
        }
    }

    public function messages(): array
    {
        return [
            'required' => 'Campo obrigatório.',
            'itemId.exists' => 'Item não encontrado.',
            'deliveryRating.between' => 'A nota precisa ser de 1 a 5.',
            'qualityRating.between' => 'A nota precisa ser de 1 a 5.',
            'conformityRating.between' => 'A nota precisa ser de 1 a 5.',
            'valueRating.between' => 'A nota precisa ser de 1 a 5.',
            'tagIds.min' => 'Marque pelo menos uma tag.',
            'tagIds.*.exists' => 'Tag não encontrada.',
            'comment.max' => 'O comentário pode ter até 1000 caracteres.',
            'media.max' => 'No máximo 6 arquivos.',
            'media.*.mimes' => 'Envie foto (JPG, PNG ou WebP) ou vídeo (MP4 ou WebM).',
            'media.*.max' => 'Cada arquivo pode ter até 50 MB.',
        ];
    }
}
