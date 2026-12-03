<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response as Status;

class GuidedCameraController extends Controller
{
    private const HINTS = ['move_left', 'move_right', 'move_up', 'move_down', 'closer', 'farther'];

    private const BOX_PATTERN = '/^(0(\.\d{1,4})?|1(\.0{1,4})?)(,(0(\.\d{1,4})?|1(\.0{1,4})?)){3}$/';

    public function analyze(Request $request): JsonResponse
    {
        $data = $request->validate([
            'frame' => ['required', 'file', 'mimes:jpg,jpeg', 'max:'.config('aprov.guided_camera.max_frame_kb')],
            'trackLabel' => ['nullable', 'string', 'max:40', 'regex:/^[a-z ]+$/', 'required_with:trackBox'],
            'trackBox' => ['nullable', 'string', 'regex:'.self::BOX_PATTERN, 'required_with:trackLabel'],
        ], [
            'frame.required' => 'Envie um quadro da câmera.',
            'frame.mimes' => 'O quadro precisa ser JPG.',
            'frame.max' => 'Quadro grande demais.',
            'trackLabel.*' => 'Objeto acompanhado inválido.',
            'trackBox.*' => 'Posição do objeto inválida.',
        ]);

        $tracking = isset($data['trackLabel'], $data['trackBox'])
            ? ['track_label' => $data['trackLabel'], 'track_box' => $data['trackBox']]
            : [];

        $url = config('aprov.guided_camera.url');
        $key = config('aprov.guided_camera.key');

        if (! $url || ! $key) {
            return $this->unavailable();
        }

        $frame = $request->file('frame');

        try {
            $response = Http::timeout((int) config('aprov.guided_camera.timeout_seconds'))
                ->withHeaders(['X-Cv-Key' => $key])
                ->attach('image', $frame->get(), 'frame.jpg')
                ->post(rtrim($url, '/').'/analyze', $tracking);
        } catch (ConnectionException) {
            return $this->unavailable();
        }

        if (! $response->successful()) {
            return $this->unavailable();
        }

        $box = $response->json('box');
        $hint = $response->json('hint');
        $label = $response->json('label');

        return $this->sendResponse([
            'found' => (bool) $response->json('found'),
            'centered' => (bool) $response->json('centered'),
            'hint' => in_array($hint, self::HINTS, true) ? $hint : null,
            'box' => is_array($box) && count($box) === 4 ? array_map('floatval', array_values($box)) : null,
            'label' => is_string($label) && preg_match('/^[a-z ]{1,40}$/', $label) ? $label : null,
        ]);
    }

    private function unavailable(): JsonResponse
    {
        return $this->sendError('A guia da câmera está indisponível agora. Você ainda pode tirar a foto.', [], Status::HTTP_SERVICE_UNAVAILABLE);
    }
}
