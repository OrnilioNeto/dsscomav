<?php

namespace App\Modules\Frota\Services;

use App\Support\TenantManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Guarda no cache quando o status da frota foi sincronizado pela última vez.
 *
 * É usado para decidir se vale a pena disparar uma sincronização automática
 * (fallback quando o cron do servidor não está rodando) e para exibir no
 * painel se os dados estão atualizados.
 */
class FrotaSyncState
{
    private const STATUS_KEY = 'frota:last_status_sync';

    private const ATTEMPT_KEY = 'frota:last_status_attempt';

    public static function lastStatusSync(): ?Carbon
    {
        return self::timestamp(self::key());
    }

    public static function markStatusSynced(int $processados = 0): void
    {
        try {
            Cache::put(self::key(), now()->toIso8601String(), now()->addDay());
        } catch (\Throwable $e) {
            // cache indisponível não pode derrubar a sincronização
        }
    }

    public static function isStatusStale(int $seconds = 300): bool
    {
        $ultimo = self::lastStatusSync();

        return $ultimo === null || $ultimo->lte(now()->subSeconds($seconds));
    }

    public static function markStatusAttempt(): void
    {
        try {
            Cache::put(self::attemptKey(), now()->toIso8601String(), now()->addHour());
        } catch (\Throwable $e) {
            // cache indisponível não pode derrubar a sincronização
        }
    }

    /**
     * Evita tentar a API a cada request enquanto ela está fora do ar.
     */
    public static function isStatusAttemptRecent(int $seconds = 60): bool
    {
        $ultima = self::timestamp(self::attemptKey());

        return $ultima !== null && $ultima->gt(now()->subSeconds($seconds));
    }

    public static function lockKey(): string
    {
        return 'frota:auto_status_sync:'.self::tenant();
    }

    private static function timestamp(string $key): ?Carbon
    {
        try {
            $valor = Cache::get($key);
        } catch (\Throwable $e) {
            return null;
        }

        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::parse($valor);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function key(): string
    {
        return self::STATUS_KEY.':'.self::tenant();
    }

    private static function attemptKey(): string
    {
        return self::ATTEMPT_KEY.':'.self::tenant();
    }

    private static function tenant(): string
    {
        try {
            return (string) (app(TenantManager::class)->id() ?? 'single');
        } catch (\Throwable $e) {
            return 'single';
        }
    }
}
