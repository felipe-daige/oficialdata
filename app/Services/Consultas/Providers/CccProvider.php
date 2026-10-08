<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Ccc\CccConsultaService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;

/**
 * CCC (Cadastro Centralizado de Contribuinte, SVRS) como provider do motor de consultas.
 *
 * Não fala HTTP: delega ao `CccConsultaService`, que entrega o pedido ao atendente no Chrome logado
 * do `rpa-1` (o cookie gov.br nunca sai de lá). Origem gratuita — `billable` é sempre `false`.
 *
 * Sessão caída ou atendente parado é **fatal**, não retry: reenfileirar não traz o login humano de
 * volta, e o lote ficaria preso esperando o VNC. Doc: docs/provedores/sefaz-rs/sintegra.md (2026-09-24).
 *
 * 🔴 `erro` (exceção passageira no atendente — aba fechada, navegação concorrente) é **retry**, não
 * fatal: com a sessão VIVA, a próxima tentativa responde. Até 2026-10-02 caía em fatal e o lote 817
 * saiu sem a CCC por um tropeço de segundos.
 */
class CccProvider implements ConsultaProvider
{
    public function __construct(private readonly CccConsultaService $ccc) {}

    public function nome(): string
    {
        return 'ccc';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $uf = (string) ($params['uf'] ?? '');
        $documento = (string) ($params['cnpj'] ?? $params['cpf'] ?? '');

        $r = $this->ccc->consultar($uf, $documento);

        $status = match ($r['status']) {
            'sucesso' => 'sucesso',
            'nao_encontrado' => 'nao_encontrado',
            'erro' => 'retry',
            default => 'fatal',
        };

        return new RespostaProvider(
            status: $status,
            httpCode: $status === 'sucesso' || $status === 'nao_encontrado' ? 200 : 503,
            raw: ['status' => $r['status'], 'uf' => strtoupper($uf), 'registros' => $r['registros'], 'mensagem' => $r['mensagem']],
            mensagem: $status !== 'sucesso' && $status !== 'nao_encontrado'
                ? ($r['status'] === 'sessao_expirada'
                    ? 'A sessão do CCC expirou; é preciso logar de novo no gov.br.'
                    : ($r['mensagem'] ?: 'O CCC não respondeu.'))
                : null,
            billable: false,
            price: 0.0,
        );
    }
}
