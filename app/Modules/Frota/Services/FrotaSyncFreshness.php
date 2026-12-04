<?php

namespace App\Modules\Frota\Services;

use App\Modules\Frota\Models\FrotaConfiguracao;
use App\Support\TenantManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sincronização automática de status sem depender do gestor clicar no botão.
 *
 * Quando o cron do servidor não está rodando, esta classe garante que o
 * primeiro acesso (login do motorista, dashboard ou tela de frota) atualize
 * o status de toda a frota. Um lock evita que várias requisições disparem a
 * mesma sincronização ao mesmo tempo.
 */
class FrotaSyncFreshness
{
    public function __construct(private ?JornadaSyncService $sync = null) {}

    public function refreshStatusIfStale(int $seconds = 300): bool
    {
        // Testes usam clientes fake e não devem fazer chamadas reais à API.
        if (app()->runningUnitTests()) {
            return false;
        }

        // No CLI existem comandos explícitos (frota:sync/frota:diagnostico).
        if (app()->runningInConsole()) {
            return false;
        }

        if (! (bool) config('autotrac.auto_sync_on_request', true)) {
            return false;
        }

        if (! (bool) config('autotrac.gate_enabled', false)) {
            return false;
        }

        // Em multi-tenant, só sincroniza quando há um tenant resolvido.
        // Sem isso, um super_admin poderia usar a configuração de outro
        // tenant e gravar status no lugar errado.
        $tenants = app(TenantManager::class);

        if ($tenants->isEnabled() && ! $tenants->has()) {
            return false;
        }

        try {
            $config = FrotaConfiguracao::atual();
        } catch (\Throwable $e) {
            return false;
        }

        if (! $config->ativo || ! $config->estaConfigurada()) {
            return false;
        }

        if (! FrotaSyncState::isStatusStale($seconds)) {
            return false;
        }

        // Se a última tentativa falhou há pouco, não insiste a cada request.
        if (FrotaSyncState::isStatusAttemptRecent(60)) {
            return false;
        }

        try {
            $lock = Cache::lock(FrotaSyncState::lockKey(), 180);

            // Se outra requisição já está sincronizando, usa o estado atual.
            if (! $lock->get()) {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }

        try {
            // Outra requisição pode ter terminado enquanto esperávamos o lock.
            if (! FrotaSyncState::isStatusStale($seconds)) {
                return false;
            }

            FrotaSyncState::markStatusAttempt();

            $resultado = ($this->sync ??= new JornadaSyncService)->sincronizarStatus();

            return (bool) ($resultado['ok'] ?? false);
        } catch (\Throwable $e) {
            try {
                Log::channel('system')->warning('frota_auto_sync_error', [
                    'error' => $e->getMessage(),
                    'tenant_id' => app(TenantManager::class)->id(),
                ]);
            } catch (\Throwable $ignored) {
                // log nunca derruba a requisição
            }

            return false;
        } finally {
            try {
                $lock->release();
            } catch (\Throwable $e) {
                // lock expira sozinho; não derruba a requisição
            }
        }
    }
}
