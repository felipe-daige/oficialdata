<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
 * não é número, não ordena e não diz a idade do anexo. Pode valer como link de acesso ao PDF e o robô
 * nunca a publica: inteira, só no `raw` (memória do processo); log, `erro` e `ri:certidao-conferir`
 * recebem {@see self::mascararChave()}. Os números do pedido (52444573/52444574) só
 * existem no NOME do arquivo baixado. A ordem da listagem decide exatamente três coisas, e nenhuma é
 * "qual anexo é a certidão" (isso é a prova): QUANTOS anexos se examinam quando o pedido tem mais que o
 * teto (`rpa.onr.ri_certidao_max_anexos`); qual de DUAS provas vence (a primeira); e o desempate do
 * fallback sem nome de arquivo com número (o último baixado).
 *
 * 🔴 A conferência PARA no primeiro anexo que prova ser a certidão: o que viria depois não muda o
 * resultado, só abriria um caminho de falha. Um anexo extra (não-PDF, velho) que falha sempre fazia o
 * motor repetir até desistir e estornar, com a certidão já na listagem. Antes da prova, um download que
 * falha é LEMBRADO e o exame segue; sessão caída e nó fora do ar valem para TODO anexo e param na hora.
 * Sem prova e com falha lembrada é `retry` (o anexo que não abriu podia ser a certidão): nunca se
 * entrega o recibo nem se declara "em aberto" por cima de um anexo que não se conseguiu ler.
 *
 * Só LÊ: não protocola, não gasta. Falha do robô, da sessão ou da tela é `retry` técnico,
 * sujeito ao limite de tentativas técnicas do motor.
 *
 * Desfechos de `consultar(SLUG_CONFERIR, ['protocolo' => …])` (o protocolo é normalizado: caixa alta, sem espaços):
 *  - `sucesso`: `raw['data'][0] = [arquivo, sha256, anexo_id, prova, nome_arquivo?, anexos[], numero_pedido]`,
 *    com `anexos[]` = os baixados até a parada;
 *  - `nao_encontrado` com `raw['errors'][0]` começando por `EM_ABERTO` (ainda não há documento);
 *  - `retry` (robô, sessão ou tela; `raw` traz `codigo`, `etapa` e, no download, o `anexo_id`);
 *  - `fatal` (slug desconhecido ou protocolo fora do formato do portal).
 */
class RpaRiDigitalCertidaoProvider implements ConsultaProvider
{
    public const SLUG_CONFERIR = 'ri/certidao/conferir';

    /** F4: o pedido próprio (ato pago), servido pelo `CertidaoOnrPedidoService`. */
    public const SLUG_PEDIR = 'ri/certidao/pedir';

    /** Prefixo do "ainda não há documento" — a fonte direta o reconhece em `etapa2AindaProcessando()`. */
    public const EM_ABERTO = 'RI_EM_ABERTO';

    /** O protocolo como o portal o escreve, já normalizado (`P26100250427D`). O robô recusa o que não bate. */
    private const PROTOCOLO = '/^[A-Z]{1,2}\d{6,}[A-Z]?$/D';

    /** Forma da chave opaca do anexo (10 caracteres hoje). Fora dela, a chave nunca vai ao nó. */
    private const CHAVE_ANEXO = '/^[A-Za-z0-9]{6,20}$/D';

    /**
     * O número no fim do nome do arquivo baixado: é onde está a idade. O nome inteiro só de dígitos é o
     * medido no #85 (`52444573.pdf`); depois de `_` é o do download manual (`S26100270024D_52444574.pdf`).
     * `certidao-<código>.pdf` não casa: o código do validador não é número de idade.
     */
    private const NUMERO_FINAL_DO_NOME = '/(?:^|_)(\d+)\.pdf$/i';

    /** Falha de sessão ou de transporte: vale para TODO anexo, então a conferência para na hora. */
    private const FALHAS_QUE_PARAM = ['SESSAO_EXPIRADA', 'RPA_INALCANCAVEL', 'RPA_NAO_CONFIGURADO'];

    public function __construct(private readonly RpaClient $rpa) {}

    public function nome(): string
    {
        return 'rpa_ridigital_certidao';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug === self::SLUG_PEDIR) {
            return app(\App\Services\Consultas\Cartorio\CertidaoOnrPedidoService::class)->pedir($params);
        }

        $protocolo = $this->normalizar((string) ($params['protocolo'] ?? ''));

        if ($slug !== self::SLUG_CONFERIR) {
            return $this->fatal("Conferência da certidão do RI Digital com slug desconhecido ({$slug}).");
        }

        // O robô recusa protocolo fora do formato com FORMA_INESPERADA, que aqui viraria `retry` sem fim.
        if (preg_match(self::PROTOCOLO, $protocolo) !== 1) {
            return $this->fatal($protocolo === ''
                ? 'Conferência da certidão do RI Digital sem protocolo.'
                : 'Conferência da certidão do RI Digital com protocolo fora do formato do portal ('.Str::limit($protocolo, 40).').');
        }

        if (! $this->rpa->configurado() || trim((string) config('rpa.onr.base_url', '')) === '') {
            return $this->transitoria(['codigo' => 'RPA_NAO_CONFIGURADO'], 'listagem');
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
        $comProva = null;
        $primeiraFalha = null;

        foreach ($anexos as $anexoId) {
            $doc = $this->rpa->riCertidaoDocumento($protocolo, $anexoId);

            if (($doc['estado'] ?? '') === 'FALHA') {
                if (in_array($doc['codigo'] ?? null, self::FALHAS_QUE_PARAM, true)) {
                    return $this->transitoria($doc, 'documento', $anexoId);
                }

                // Falha deste anexo (ou da tela dele): lembra a primeira e segue, o próximo pode ser a certidão.
                $primeiraFalha ??= ['resposta' => $doc, 'anexo' => $anexoId];

                continue;
            }

            // `VAZIO` é o anexo que sumiu entre a listagem e o clique: não é documento, nem é falha.
            if (($doc['estado'] ?? '') === 'SUCESSO' && filled($doc['arquivo'] ?? null)) {
                $doc['anexo_id'] = filled($doc['anexo_id'] ?? null) ? (string) $doc['anexo_id'] : $anexoId;
                $baixados[] = $doc;

                if ((bool) data_get($doc, 'prova.achado')) {
                    $comProva = $doc;

                    break;
                }
            }
        }

        // Com prova, entrega-a (uma falha lembrada antes dela não importa). Sem prova e sem falha, o motor tem
        // a trava (`FonteExigeCodigoNoPdf`): recebe o anexo mais novo para RETER o documento e avisar a equipe.
        $semProvaComFalha = $comProva === null && $primeiraFalha !== null;
        $escolhido = $comProva ?? ($semProvaComFalha || $baixados === [] ? null : $this->maisNovoPeloNome($baixados));

        Log::info('RI Digital conferência da certidão', [
            'protocolo' => $protocolo,
            'anexos' => array_map(self::mascararChave(...), $anexos),
            'baixados' => count($baixados),
            'escolhido' => isset($escolhido['anexo_id']) ? self::mascararChave((string) $escolhido['anexo_id']) : null,
            'com_prova' => $comProva !== null,
            'falha' => $primeiraFalha === null ? null : ($primeiraFalha['resposta']['codigo'] ?? 'DESCONHECIDO').' no anexo '.self::mascararChave($primeiraFalha['anexo']),
            'listagem_ms' => $lista['duracao_ms'] ?? null,
        ]);

        if ($semProvaComFalha) {
            return $this->transitoria($primeiraFalha['resposta'], 'documento', $primeiraFalha['anexo']);
        }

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

    /** Caixa alta e sem espaços nas pontas: o portal escreve `P26100250427D`, e quem chama nem sempre. */
    private function normalizar(string $protocolo): string
    {
        return strtoupper(trim($protocolo));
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
            if (! is_array($pedido) || $this->normalizar((string) ($pedido['numero_pedido'] ?? '')) !== $protocolo) {
                continue;
            }

            foreach ((array) ($pedido['itens'] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $chave = $item['anexo_id'] ?? null;

                if (is_string($chave) && preg_match(self::CHAVE_ANEXO, $chave) === 1) {
                    if (! in_array($chave, $chaves, true)) {
                        $chaves[] = $chave;
                    }

                    continue;
                }

                // O robô não escolhe entre 2 ou mais chaves na mesma célula e manda `anexo_id` nulo: o item fica
                // de fora, e um pedido só com itens assim ficaria "em aberto" para sempre. Deixa rastro.
                $candidatos = count((array) ($item['anexo_ids_candidatos'] ?? []));
                if (blank($chave) && $candidatos >= 2) {
                    Log::warning('RI Digital: item sem anexo_id e com candidatos ambíguos, ignorado', [
                        'protocolo' => $protocolo,
                        'candidatos' => $candidatos,
                    ]);
                }
            }
        }

        $teto = max(1, (int) config('rpa.onr.ri_certidao_max_anexos', 3));
        if (count($chaves) > $teto) {
            Log::warning('RI Digital: pedido com mais anexos que o teto, só os primeiros serão examinados', [
                'protocolo' => $protocolo,
                'anexos' => count($chaves),
                'teto' => $teto,
            ]);
        }

        return array_slice($chaves, 0, $teto);
    }

    /**
     * A chave do anexo como pode aparecer fora do provider (log, `erro`, saída de comando): os 3
     * primeiros caracteres, `…` e o tamanho — `Red…(10)`. Chave de até 3 caracteres não mostra prefixo.
     */
    public static function mascararChave(string $chave): string
    {
        $tamanho = mb_strlen($chave);

        return ($tamanho > 3 ? mb_substr($chave, 0, 3) : '').'…('.$tamanho.')';
    }

    /**
     * O anexo MAIS NOVO dentre os baixados, para quando nenhum prova ser a certidão. A chave do anexo
     * é opaca e não diz a idade; ela está no fim do nome do arquivo (`52444574.pdf` ou `..._52444574.pdf`)
     * — vale o maior número, comparado como número. Sem esse padrão em nenhum nome, o último baixado.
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

    /** Pedido que a conferência nunca poderia atender: recusa na porta, sem chamar o nó e sem cobrar. */
    private function fatal(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('fatal', 422, [], $mensagem, billable: false, price: 0.0);
    }

    /** O portal respondeu e ainda não há documento: o motor segue conferindo, nunca falha o pedido. */
    private function emAberto(string $motivo): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200, ['errors' => [self::EM_ABERTO.': '.$motivo]], $motivo,
            billable: false, price: 0.0, origemRespondeu: true);
    }

    /**
     * Falha do robô, da sessão ou da tela: reconferir resolve. Não declara que a origem respondeu.
     * No download, `$anexoId` nomeia o anexo que falhou: inteiro no `raw`, mascarado na mensagem, que o
     * motor grava em `certidao_pedidos.erro`.
     */
    private function transitoria(array $r, string $etapa, ?string $anexoId = null): RespostaProvider
    {
        $codigo = filled($r['codigo'] ?? null) ? (string) $r['codigo'] : 'DESCONHECIDO';
        $raw = ['codigo' => $codigo, 'etapa' => $etapa];
        if ($anexoId !== null) {
            $raw['anexo_id'] = $anexoId;
        }

        return new RespostaProvider('retry', 503, $raw,
            "RI Digital ({$etapa}): {$codigo}".($anexoId !== null ? ' no anexo '.self::mascararChave($anexoId) : '').(filled($r['mensagem'] ?? null) ? ' - '.$r['mensagem'] : ''),
            billable: false, price: 0.0);
    }
}
