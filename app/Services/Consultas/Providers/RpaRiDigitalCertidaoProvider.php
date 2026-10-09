<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * Conferência própria da certidão de inteiro teor do RI Digital, pelo nó `rpa-onr` e a conta PJ.
 * A visualização de matrícula tem provider próprio (`RpaRiDigitalVmProvider`).
 * docs/provedores/onr/robos-matricula-certidao.md
 *
 * 🔴 A escolha do documento é pela PROVA, nunca pela ordem da tela. Pedido #85 (2026-10-08): o
 * cartório anexou o recibo do pedido antes da certidão e a revenda, que baixa só o 1º anexo,
 * entregou o recibo como certidão.
 *
 * 🔴 `anexo_id` é a chave OPACA que o portal dá a cada anexo (`DownloadAnexosPedidos.aspx?c=<chave>`):
 * não é número, não ordena e não diz a idade do anexo. A ordem da listagem só decide QUANTOS anexos
 * se examinam quando o pedido tem mais que o teto (`rpa.onr.ri_certidao_max_anexos`) — nunca qual
 * deles é entregue. Os números do pedido (52444573/52444574) só existem no NOME do arquivo baixado.
 *
 * Só LÊ: não protocola, não gasta. Falha do robô, da sessão ou da tela é `retry` — o motor nunca
 * mata um pedido pago por isso.
 *
 * Desfechos de `consultar(SLUG_CONFERIR, ['protocolo' => …])`:
 *  - `sucesso`: `raw['data'][0] = [arquivo, sha256, anexo_id, prova, nome_arquivo?, anexos[], numero_pedido]`;
 *  - `nao_encontrado` com `raw['errors'][0]` começando por `EM_ABERTO` (ainda não há documento);
 *  - `retry` (robô, sessão ou tela) e `fatal` (slug ou protocolo inválido).
 */
class RpaRiDigitalCertidaoProvider implements ConsultaProvider
{
    public const SLUG_CONFERIR = 'ri/certidao/conferir';

    /** Prefixo do "ainda não há documento" — a fonte direta o reconhece em `etapa2AindaProcessando()`. */
    public const EM_ABERTO = 'RI_EM_ABERTO';

    /** Forma da chave opaca do anexo (10 caracteres hoje). Fora dela, a chave nunca vai ao nó. */
    private const CHAVE_ANEXO = '/^[A-Za-z0-9]{6,20}$/D';

    /** O número no fim do nome do arquivo baixado (`S26100270024D_52444574.pdf`): é onde está a idade. */
    private const NUMERO_FINAL_DO_NOME = '/_(\d+)\.pdf$/i';

    public function __construct(private readonly RpaClient $rpa) {}

    public function nome(): string
    {
        return 'rpa_ridigital_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $protocolo = trim((string) ($params['protocolo'] ?? ''));

        if ($slug !== self::SLUG_CONFERIR || $protocolo === '') {
            return new RespostaProvider('fatal', 422, [], "Conferência da certidão do RI Digital sem slug ou protocolo válidos ({$slug}).",
                billable: false, price: 0.0);
        }

        $lista = $this->rpa->riCertidaoListagem($protocolo);
        if (($lista['estado'] ?? '') === 'FALHA') {
            return $this->transitoria($lista, 'listagem');
        }

        $anexos = $this->anexosDe($lista, $protocolo);
        if ($anexos === []) {
            return $this->emAberto("o pedido {$protocolo} ainda não tem documento na listagem do RI Digital");
        }

        $baixados = [];
        foreach ($anexos as $anexoId) {
            $doc = $this->rpa->riCertidaoDocumento($protocolo, $anexoId);
            if (($doc['estado'] ?? '') === 'FALHA') {
                return $this->transitoria($doc, 'documento');
            }
            // `VAZIO` é o anexo que sumiu entre a listagem e o clique: não é documento, nem é falha.
            if (($doc['estado'] ?? '') === 'SUCESSO' && filled($doc['arquivo'] ?? null)) {
                $doc['anexo_id'] = filled($doc['anexo_id'] ?? null) ? (string) $doc['anexo_id'] : $anexoId;
                $baixados[] = $doc;
            }
        }

        // Entrega o PRIMEIRO baixado que prova ser a certidão. Sem prova em nenhum, o motor tem a trava
        // (`FonteExigeCodigoNoPdf`): recebe o anexo mais novo para RETER o documento e avisar a equipe.
        $comProva = collect($baixados)->first(fn (array $d) => (bool) data_get($d, 'prova.achado'));
        $escolhido = $comProva ?? ($baixados === [] ? null : $this->maisNovoPeloNome($baixados));

        Log::info('RI Digital conferência da certidão', [
            'protocolo' => $protocolo,
            'anexos' => $anexos,
            'escolhido' => $escolhido['anexo_id'] ?? null,
            'com_prova' => $comProva !== null,
            'listagem_ms' => $lista['duracao_ms'] ?? null,
        ]);

        if ($escolhido === null) {
            return $this->emAberto("nenhum anexo do pedido {$protocolo} pôde ser baixado ainda");
        }

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'arquivo' => (string) $escolhido['arquivo'],
            'sha256' => $escolhido['sha256'] ?? null,
            ...$this->resumoDoAnexo($escolhido),
            'anexos' => array_map($this->resumoDoAnexo(...), $baixados),
            'numero_pedido' => $protocolo,
        ]]], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * As chaves dos anexos do pedido, na ordem da listagem, até o teto de anexos por conferência.
     * Só o pedido pedido: a listagem pode trazer outros, e anexo de outro pedido nunca é examinado.
     *
     * @return list<string>
     */
    private function anexosDe(array $lista, string $protocolo): array
    {
        $chaves = [];

        foreach ((array) ($lista['pedidos'] ?? []) as $pedido) {
            if (! is_array($pedido) || ($pedido['numero_pedido'] ?? null) !== $protocolo) {
                continue;
            }

            foreach ((array) ($pedido['itens'] ?? []) as $item) {
                $chave = is_array($item) ? ($item['anexo_id'] ?? null) : null;

                if (is_string($chave) && preg_match(self::CHAVE_ANEXO, $chave) === 1 && ! in_array($chave, $chaves, true)) {
                    $chaves[] = $chave;
                }
            }
        }

        return array_slice($chaves, 0, max(1, (int) config('rpa.onr.ri_certidao_max_anexos', 3)));
    }

    /**
     * O anexo MAIS NOVO dentre os baixados, para quando nenhum prova ser a certidão. A chave do anexo
     * é opaca e não diz a idade; ela está no fim do nome do arquivo (`..._52444574.pdf`) — vale o maior
     * número, comparado como número. Sem esse padrão em nenhum nome, o último baixado.
     *
     * @param  non-empty-list<array<string, mixed>>  $baixados
     * @return array<string, mixed>
     */
    private function maisNovoPeloNome(array $baixados): array
    {
        $escolhido = null;
        $maior = null;

        foreach ($baixados as $doc) {
            if (preg_match(self::NUMERO_FINAL_DO_NOME, (string) ($doc['nome_arquivo'] ?? ''), $m) !== 1) {
                continue;
            }

            if ($maior === null || strnatcmp($m[1], $maior) >= 0) {
                [$maior, $escolhido] = [$m[1], $doc];
            }
        }

        return $escolhido ?? $baixados[array_key_last($baixados)];
    }

    /**
     * O que se guarda de cada anexo baixado. `nome_arquivo` (nome original, campo opcional da resposta
     * do documento) só aparece quando veio.
     *
     * @return array{anexo_id: string, prova: mixed, nome_arquivo?: string}
     */
    private function resumoDoAnexo(array $doc): array
    {
        $resumo = ['anexo_id' => (string) $doc['anexo_id'], 'prova' => $doc['prova'] ?? null];

        if (filled($doc['nome_arquivo'] ?? null)) {
            $resumo['nome_arquivo'] = (string) $doc['nome_arquivo'];
        }

        return $resumo;
    }

    /** O portal respondeu e ainda não há documento: o motor segue conferindo, nunca falha o pedido. */
    private function emAberto(string $motivo): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200, ['errors' => [self::EM_ABERTO.': '.$motivo]], $motivo,
            billable: false, price: 0.0, origemRespondeu: true);
    }

    /** Falha do robô, da sessão ou da tela: reconferir resolve. Não declara que a origem respondeu. */
    private function transitoria(array $r, string $etapa): RespostaProvider
    {
        $codigo = filled($r['codigo'] ?? null) ? (string) $r['codigo'] : 'DESCONHECIDO';

        return new RespostaProvider('retry', 503, ['codigo' => $codigo, 'etapa' => $etapa],
            "RI Digital ({$etapa}): {$codigo}".(filled($r['mensagem'] ?? null) ? ' — '.$r['mensagem'] : ''),
            billable: false, price: 0.0);
    }
}
