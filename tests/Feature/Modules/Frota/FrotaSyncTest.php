<?php

namespace Tests\Feature\Modules\Frota;

use App\Modules\Frota\Models\FrotaJornada;
use App\Modules\Frota\Models\FrotaMotorista;
use App\Modules\Frota\Models\FrotaVeiculo;
use App\Modules\Frota\Services\DriverPresenceService;
use App\Modules\Frota\Services\FrotaSyncState;
use App\Modules\Frota\Services\JornadaSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeAutotracClient;
use Tests\Support\FrotaTestHelpers;
use Tests\TestCase;

class FrotaSyncTest extends TestCase
{
    use FrotaTestHelpers;
    use RefreshDatabase;

    private FakeAutotracClient $fake;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-04 12:00:00');
        Cache::flush();
        config([
            'autotrac.gate_enabled' => true,
            'autotrac.auto_sync_on_request' => false,
        ]);

        $this->fake = new FakeAutotracClient;
        $this->configurarFrota();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function sync(): JornadaSyncService
    {
        return new JornadaSyncService($this->fake);
    }

    private function statusOnline(string $cpf, int $driverCode, int $vehicleCode): void
    {
        $this->fake->statusData[] = [
            'DriverCode' => $driverCode,
            'DriverName' => 'Motorista '.$driverCode,
            'DriverCPF' => $cpf,
            'VehicleCode' => $vehicleCode,
            'VehicleName' => 'CAVALO '.$vehicleCode,
            'VehicleAddress' => '123456',
            'ExcessJourney' => false,
            'ExcessExtendedJourney' => false,
        ];
    }

    private function logAberto(int $vehicleCode, string $cpf, string $loginTime): void
    {
        $this->fake->logsData[$vehicleCode] = [[
            'LoginTime' => $loginTime,
            'LogoutTime' => '1970-01-01T00:00:00-03:00',
            'DriverCPF' => $cpf,
            'DriverName' => 'Motorista',
            'VehicleName' => 'CAVALO '.$vehicleCode,
        ]];
    }

    public function test_falha_no_driverlogs_nao_marca_motorista_online_com_login_antigo(): void
    {
        $usuario = $this->criarUsuario('10763021490', 'motorista', $this->criarRole('usuario'));
        $motorista = $this->criarMotorista($usuario, [
            'code' => 100,
            'status' => FrotaMotorista::STATUS_OFFLINE,
            'ultimo_login_em' => now()->subDay(),
        ]);

        $this->statusOnline('10763021490', 100, 10);
        $this->fake->logsError = 'Timeout';

        $resultado = $this->sync()->sincronizarStatus();

        $this->assertTrue($resultado['ok']);
        $motorista->refresh();

        $this->assertNotSame(FrotaMotorista::STATUS_ONLINE, $motorista->status);
        $this->assertNull($motorista->jornadaAberta);
    }

    public function test_driverlogs_com_outro_motorista_nao_marca_online(): void
    {
        $usuarioA = $this->criarUsuario('10763021490', 'motorista', $this->criarRole('usuario'));
        $motoristaA = $this->criarMotorista($usuarioA, ['code' => 100]);

        $usuarioB = $this->criarUsuario('03318717428', 'motorista', $this->criarRole('usuario'));
        $motoristaB = $this->criarMotorista($usuarioB, ['code' => 200]);

        $this->statusOnline('10763021490', 100, 10);
        $this->statusOnline('03318717428', 200, 10);
        $this->logAberto(10, '10763021490', '2026-11-04T10:00:00-03:00');

        $this->sync()->sincronizarStatus();

        $motoristaA->refresh();
        $motoristaB->refresh();

        $this->assertSame(FrotaMotorista::STATUS_ONLINE, $motoristaA->status);
        $this->assertNotSame(FrotaMotorista::STATUS_ONLINE, $motoristaB->status);
    }

    public function test_motorista_que_desaparece_do_status_fica_offline_e_fecha_jornada(): void
    {
        $usuario = $this->criarUsuario('10763021490', 'motorista', $this->criarRole('usuario'));
        $motorista = $this->criarMotorista($usuario, [
            'code' => 100,
            'status' => FrotaMotorista::STATUS_ONLINE,
            'ultimo_login_em' => now()->subHours(2),
        ]);

        $veiculo = FrotaVeiculo::create([
            'code' => 10,
            'name' => 'CAVALO 10',
            'ativo' => true,
        ]);

        FrotaJornada::create([
            'frota_veiculo_id' => $veiculo->id,
            'frota_motorista_id' => $motorista->id,
            'driver_cpf' => '10763021490',
            'login_time' => now()->subHours(2),
            'aberta' => true,
        ]);

        $this->fake->statusData = [];

        $this->sync()->sincronizarStatus();

        $motorista->refresh();
        $jornada = FrotaJornada::where('frota_motorista_id', $motorista->id)->first();

        $this->assertSame(FrotaMotorista::STATUS_OFFLINE, $motorista->status);
        $this->assertFalse($jornada->aberta);
        $this->assertNull($jornada->logout_time);
    }

    public function test_horas_da_sessao_usam_a_jornada_aberta_e_nao_o_ultimo_login(): void
    {
        $usuario = $this->criarUsuario('10763021490', 'motorista', $this->criarRole('usuario'));
        $motorista = $this->criarMotorista($usuario, [
            'code' => 100,
            'status' => FrotaMotorista::STATUS_ONLINE,
            'ultimo_login_em' => now()->subDay(),
        ]);

        $veiculo = FrotaVeiculo::create([
            'code' => 10,
            'name' => 'CAVALO 10',
            'ativo' => true,
        ]);

        FrotaJornada::create([
            'frota_veiculo_id' => $veiculo->id,
            'frota_motorista_id' => $motorista->id,
            'driver_cpf' => '10763021490',
            'login_time' => now()->subHour(),
            'aberta' => true,
        ]);

        $motorista->refresh();

        $this->assertSame(1.0, $motorista->horasSessao());
    }

    public function test_status_online_sem_jornada_aberta_nao_calcula_jornada_excedida(): void
    {
        $usuario = $this->criarUsuario('10763021490', 'motorista', $this->criarRole('usuario'));
        $motorista = $this->criarMotorista($usuario, [
            'code' => 100,
            'status' => FrotaMotorista::STATUS_ONLINE,
            'verificado_em' => now()->subMinute(),
            'ultimo_login_em' => now()->subDay(),
        ]);

        $this->statusOnline('10763021490', 100, 10);
        $this->logAberto(10, '10763021490', '2026-11-04T10:00:00-03:00');

        $acesso = (new DriverPresenceService($this->sync()))->avaliar($usuario);

        $this->assertTrue($acesso['liberado']);
        $this->assertSame('autotrac', $acesso['origem']);
    }

    public function test_jornada_antiga_no_banco_e_reconfirmada_ao_vivo_antes_de_bloquear(): void
    {
        $usuario = $this->criarUsuario('10763021490', 'motorista', $this->criarRole('usuario'));
        $motorista = $this->criarMotorista($usuario, [
            'code' => 100,
            'status' => FrotaMotorista::STATUS_ONLINE,
            'verificado_em' => now()->subMinute(),
            'ultimo_login_em' => now()->subDay(),
        ]);

        $veiculo = FrotaVeiculo::create([
            'code' => 10,
            'name' => 'CAVALO 10',
            'ativo' => true,
        ]);

        FrotaJornada::create([
            'frota_veiculo_id' => $veiculo->id,
            'frota_motorista_id' => $motorista->id,
            'driver_cpf' => '10763021490',
            'login_time' => now()->subHours(20),
            'aberta' => true,
        ]);

        $this->statusOnline('10763021490', 100, 10);
        $this->logAberto(10, '10763021490', '2026-11-04T10:00:00-03:00');

        $acesso = (new DriverPresenceService($this->sync()))->avaliar($usuario);

        $this->assertTrue($acesso['liberado']);
        $this->assertSame('autotrac', $acesso['origem']);
        $this->assertLessThan(12, $acesso['horas_sessao']);
    }

    public function test_estado_de_sync_marca_status_atualizado(): void
    {
        $this->assertTrue(FrotaSyncState::isStatusStale());

        FrotaSyncState::markStatusSynced(1);

        $this->assertFalse(FrotaSyncState::isStatusStale());
    }
}
