<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MasivosAccess
{
    public const ORIGIN = 'https://masivos.glecolombia.com';

    public function exchange(string $code): ?array
    {
        return $this->request('exchange', ['code' => $code]);
    }

    public function active(array $grant): bool
    {
        if ($grant['expires'] <= time()) {
            return false;
        }
        $current = $this->request('check', ['grant' => $grant['grant']]);
        return $current && $current['email'] === $grant['email'];
    }

    private function request(string $action, array $data): ?array
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(6)
                ->post(self::ORIGIN.'/api/sso/'.$action, $data);
        } catch (ConnectionException $e) {
            abort(503, 'Masivos no responde. Recarga Precintos para volver a intentar.');
        }
        if ($response->serverError()) {
            abort(503, 'No se pudo verificar la sesión de Masivos.');
        }
        $result = $response->json();
        if (!$response->ok() || !is_array($result)
            || !is_string($result['grant'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $result['grant'])
            || !is_int($result['expires'] ?? null) || $result['expires'] <= time()
            || !is_string($result['email'] ?? null) || !filter_var($result['email'], FILTER_VALIDATE_EMAIL)
            || !str_ends_with($result['email'], '@glecolombia.com')) {
            return null;
        }
        return array_intersect_key($result, array_flip(['email', 'grant', 'expires']));
    }
}
