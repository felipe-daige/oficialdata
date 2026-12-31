<?php

namespace App\Services\Consultas\Rfb;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Certidões de Regularidade Fiscal da Receita (CND de PJ e PF, obra) pela tela
 * `servicos.receitafederal.gov.br/servico/certidoes/`, no Chrome do CIB do rpa-1.
 *
 * Por que fila de arquivo, e não HTTP do rpa-1 (medido em 22/12/2026): a porta da tela
 * (`validar-contribuinte`, com hCaptcha) recusa Chrome limpo com `023`, como desde 09/2026, e abre sem
 * desafio no Chrome do CIB, logado no portal com o e-CNPJ. Quem mantém essa sessão viva e reloga é o
 * `docker/rpa/ferramentas/cib-atendente.mjs`, que atende esta segunda fila numa aba própria
 * (`rfb-certidoes.mjs`). Mesmo molde do {@see \App\Services\Consultas\Cib\CibConsultaService}.
 *
 * Devolve o contrato do robô antigo (`RpaClient::cndFederalEmitir`), que o
 * {@see \App\Services\Consultas\Providers\RfbCertidoesProvider} já interpreta:
 * `{estado: SUCESSO|FALHA, pdf?, via?, nome?, certidao?, codigo?, mensagem?, tentativas?}`.
 * Doc: docs/provedores/receita-federal/cnd-federal.md.
 */
class CertidoesFila
{
    private const RAIZ = 'rpa/rfb-certidoes';

    /** O atendente grava batimento a cada 30 s; 90 s sem batimento = ele parou. */
    private const BATIMENTO_MAX_SEGUNDOS = 90;

    /** Chaves da resposta que seguem para o provider. O resto do arquivo fica aqui. */
    private const CHAVES = ['estado', 'pdf', 'via', 'nome', 'certidao', 'codigo', 'mensagem', 'tentativas'];

    /**
     * @param  'PJ'|'PF'|'OBRA'|'ITR'  $tipo
     * @return array<string, mixed>
     */
    public function emitir(string $ni, string $tipo = 'PJ', ?string $nascimento = null, ?string $afericao = null, ?int $esperaSegundos = null): array
    {
        if (! $this->atendenteVivo()) {
            return ['estado' => 'FALHA', 'codigo' => 'ATENDENTE_PARADO', 'mensagem' => 'O atendente das certidões da Receita está parado.'];
        }

        $disco = Storage::disk('local');
        $id = (string) Str::uuid();
        $pedido = self::RAIZ."/pedidos/{$id}.json";
        $resposta = self::RAIZ."/respostas/{$id}.json";

        // Escrita atômica: o atendente só enxerga `*.json`, então o `.tmp` nunca é lido pela metade.
        $disco->put("{$pedido}.tmp", json_encode($this->pedidoPara($id, $ni, $tipo, $nascimento, $afericao)));
        $disco->move("{$pedido}.tmp", $pedido);

        $limite = microtime(true) + ($esperaSegundos ?? (int) config('rpa.rfb_certidoes.espera', 170));
        while (microtime(true) < $limite) {
            if ($disco->exists($resposta)) {
                $dados = (array) json_decode((string) $disco->get($resposta), true);
                // A resposta leva o PDF: lida, sai do disco compartilhado na hora.
                $disco->delete($resposta);

                $saida = array_intersect_key($dados, array_flip(self::CHAVES));

                return isset($saida['estado'])
                    ? $saida
                    : ['estado' => 'FALHA', 'codigo' => 'RESPOSTA_ILEGIVEL', 'mensagem' => 'O atendente devolveu uma resposta ilegível.'];
            }
            $this->aguardar();
        }

        // Desistiu: tira o pedido da fila para o atendente não emitir para ninguém.
        $disco->delete($pedido);

        return ['estado' => 'FALHA', 'codigo' => 'SEM_RESPOSTA_ATENDENTE', 'mensagem' => 'A Receita não respondeu a tempo.'];
    }

    /** @return array<string, string> */
    public function pedidoPara(string $id, string $ni, string $tipo, ?string $nascimento, ?string $afericao): array
    {
        return array_filter([
            'id' => $id,
            'tipo' => strtoupper($tipo),
            'ni' => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $ni)),
            'nascimento' => $tipo === 'PF' ? self::dataIso($nascimento) : null,
            'afericao' => $tipo === 'OBRA' ? $afericao : null,
            'criado_em' => now()->toIso8601String(),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** O atendente só aceita `AAAA-MM-DD`; o cadastro guarda também `DD/MM/AAAA` e data com hora. */
    private static function dataIso(?string $data): ?string
    {
        $data = trim((string) $data);

        return match (true) {
            (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $m) => "{$m[1]}-{$m[2]}-{$m[3]}",
            (bool) preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $m) => "{$m[3]}-{$m[2]}-{$m[1]}",
            default => $data !== '' ? $data : null,
        };
    }

    public function atendenteVivo(): bool
    {
        $disco = Storage::disk('local');
        $arquivo = self::RAIZ.'/status.json';
        if (! $disco->exists($arquivo)) {
            return false;
        }
        $ts = ((array) json_decode((string) $disco->get($arquivo), true))['ts'] ?? null;

        return is_string($ts) && Carbon::parse($ts)->diffInSeconds(now(), true) <= self::BATIMENTO_MAX_SEGUNDOS;
    }

    /** Intervalo do polling; separado para o teste fazer o papel do atendente. */
    protected function aguardar(): void
    {
        usleep(250_000);
    }
}
