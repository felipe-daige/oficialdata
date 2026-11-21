<?php

use App\Services\Consultas\Fontes\FonteAppConsultaAiBase;
use Illuminate\Support\Facades\Http;

function fonteAppConsultaAiDouble(string $entrada = 'placa', bool $organizado = false): FonteAppConsultaAiBase
{
    return new class($entrada, $organizado) extends FonteAppConsultaAiBase
    {
        public ?array $recebido = null;

        public function __construct(private string $in, private bool $org) {}

        public function chave(): string
        {
            return 'double_appconsultaai';
        }

        public function custoCreditos(): float
        {
            return 1.0;
        }

        public function slug(): string
        {
            return 'veicular/teste';
        }

        protected function entrada(): string
        {
            return $this->in;
        }

        protected function lerOrganizado(): bool
        {
            return $this->org;
        }

        protected function mapearSucesso(array $data): array
        {
            $this->recebido = $data;

            return ['status' => 'Positiva', 'total' => count($data)];
        }
    };
}

it('placa_invalida_recusa_sem_chamar', function () {
    Http::fake();
    $fonte = fonteAppConsultaAiDouble();

    expect($fonte->aplicavelPara(['placa' => 'XX12']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('placa')
        ->and($fonte->aplicavelPara(['placa' => 'abc-1d23']))->toBeTrue()
        ->and($fonte->params(['placa' => 'abc-1d23']))->toBe(['documento' => 'ABC1D23', 'include_pdf' => false])
        ->and($fonte->provider())->toBe('appconsultaai');

    Http::assertNothingSent();
});

it('documento_e_params_por_padrao', function () {
    $fonte = fonteAppConsultaAiDouble('documento');

    expect($fonte->aplicavelPara(['documento' => '111.444.777-35']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '123']))->toBeFalse()
        ->and($fonte->params(['documento' => '111.444.777-35']))->toBe(['documento' => '11144477735', 'include_pdf' => false]);
});

it('erro_do_provedor_vira_nao_consultada', function () {
    $fonte = fonteAppConsultaAiDouble();

    $out = $fonte->normalizar(['message' => 'Saldo insuficiente'], 'fatal');

    expect($out['double_appconsultaai']['status'])->toBe('NAO_CONSULTADA')
        ->and($out['double_appconsultaai']['status_consulta'])->toBe('INDISPONIVEL')
        ->and($out['double_appconsultaai']['mensagem'])->toBe('Saldo insuficiente')
        ->and($out['consultas_realizadas'])->toBe(['double_appconsultaai'])
        ->and($fonte->recebido)->toBeNull();
});

it('sucesso_chama_mapearSucesso_com_data', function () {
    $fonte = fonteAppConsultaAiDouble();

    $out = $fonte->normalizar(['query_id' => 'q1', 'data' => ['a' => 1, 'b' => 2]]);

    expect($fonte->recebido)->toBe(['a' => 1, 'b' => 2])
        ->and($out['double_appconsultaai']['status'])->toBe('Positiva')
        ->and($out['double_appconsultaai']['status_consulta'])->toBe('SUCESSO');
});

it('subclasse_pode_ler_data_organizado', function () {
    $fonte = fonteAppConsultaAiDouble('documento', true);

    $fonte->normalizar(['data' => ['organizado' => ['x' => 1], 'bruto' => []]]);

    expect($fonte->recebido)->toBe(['x' => 1]);
});

it('pronta_exige_token_e_gate', function () {
    $fonte = fonteAppConsultaAiDouble();

    config(['consultas.providers.appconsultaai.token' => 'x', 'advocacia.fontes_publicas_liberadas' => []]);
    expect($fonte->pronta())->toBeFalse();

    config(['advocacia.fontes_publicas_liberadas' => ['double_appconsultaai']]);
    expect($fonte->pronta())->toBeTrue();

    config(['consultas.providers.appconsultaai.token' => '']);
    expect($fonte->pronta())->toBeFalse();
});

it('organizado_ausente_vira_indeterminado', function () {
    $fonte = fonteAppConsultaAiDouble('documento', true);

    $out = $fonte->normalizar(['query_id' => 'q1', 'data' => ['bruto' => ['x' => 1]]]);

    expect($fonte->recebido)->toBeNull()
        ->and($out['double_appconsultaai']['status'])->toBe('INDETERMINADO')
        ->and($out['double_appconsultaai']['status_consulta'])->toBe('INDETERMINADO')
        ->and($out['double_appconsultaai']['mensagem'])->toBe('A origem respondeu sem o bloco organizado.');
});
