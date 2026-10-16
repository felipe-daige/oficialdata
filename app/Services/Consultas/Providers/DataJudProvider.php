<?php

namespace App\Services\Consultas\Providers;

use App\Models\Processo;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Support\Facades\Http;

/**
 * DataJud (CNJ) — a trilha COMPLETA de um processo, por número.
 *
 * Contrato em `config('consultas.providers.datajud')`.
 *
 * ## Por que existe, sendo que já lemos e-SAJ e PJe
 *
 * 🔴 **A consulta pública do PJe corta os movimentos em 15 e não oferece paginação para o resto** —
 * medido em 6 processos do TJMG (43, 156, 99, 106, 71 e 16 declarados; todos exibiram 15). O e-SAJ
 * entrega a trilha inteira; o PJe, não. Sem este provider, todo tribunal da família PJe entrega
 * histórico decepado, e o cliente não tem como saber o que falta.
 *
 * O DataJud fecha exatamente essa lacuna: no `1260282-31.1999.8.13.0024` ele devolve **699
 * movimentos distintos** (2002→2026) onde o PJe declara 43 e mostra 15.
 *
 * ## O que ele é, e o que ele NÃO é
 *
 * ✅ Histórico e enriquecimento por NÚMERO. Grátis, sem captcha, sem proxy, ~90 tribunais.
 *
 * 🔴 **Nunca alerta.** 2 a 4 semanas de atraso (zero documentos atualizados nos últimos 7 dias no
 * TJSP e no TRF4, em 2026-09-02). Quem avisa que o processo andou é o e-SAJ/PJe ao vivo. Este
 * provider declara o atraso em `defasagem_dias` para a tela nunca apresentá-lo como tempo real.
 *
 * 🔴 **Não acha processo por parte** — o documento não tem polo, nome, CPF/CNPJ nem advogado.
 *
 * ## Um número, VÁRIAS peças
 *
 * O índice guarda um documento por peça/instância do mesmo número: o processo medido tem 17
 * (1º grau, apelação, embargos, REsp, RExt, agravos). A trilha real é a UNIÃO deles — pegar só o
 * primeiro devolveria uma fatia arbitrária (no teste, veio o Recurso Especial, não o 1º grau).
 */
class DataJudProvider implements ConsultaProvider
{
    public function nome(): string
    {
        return 'datajud';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));

        if (strlen($numero) !== 20) {
            return $this->erro('o DataJud endereça por NÚMERO CNJ (20 dígitos) — não por parte');
        }

        $alias = $this->aliasDoNumero($numero);

        if ($alias === null) {
            return $this->erro('não sei o índice do DataJud para o tribunal deste número');
        }

        $chave = trim((string) config('consultas.providers.datajud.api_key'));

        if ($chave === '') {
            return $this->erro('DATAJUD_API_KEY ausente — a chave pública do CNJ rotaciona');
        }

        $base = rtrim((string) config('consultas.providers.datajud.base_url'), '/');

        try {
            $resposta = Http::timeout((int) config('consultas.providers.datajud.timeout', 30))
                ->withHeaders(['Authorization' => 'APIKey '.$chave])
                ->acceptJson()
                ->post("{$base}/api_publica_{$alias}/_search", [
                    'size' => (int) config('consultas.providers.datajud.max_pecas', 30),
                    'query' => ['match' => ['numeroProcesso' => $numero]],
                ]);
        } catch (\Throwable $e) {
            return $this->retry('DataJud inalcançável: '.$e->getMessage());
        }

        if ($resposta->status() === 401 || $resposta->status() === 403) {
            // 🔴 Chave revogada é o caso ESPERADO aqui, não uma anomalia: a pública do CNJ rotaciona
            // e a antiga passa a devolver `unable to find apikey`. `retry` e não `erro` porque
            // trocar a chave no `.env` conserta sem tocar em código.
            return $this->retry('DataJud recusou a credencial — a chave pública do CNJ rotacionou');
        }

        if (! $resposta->successful()) {
            return $this->retry('DataJud devolveu HTTP '.$resposta->status());
        }

        $raiz = json_decode($resposta->body());
        if (! ($raiz instanceof \stdClass) || ! is_array($raiz->hits->hits ?? null)
            || property_exists($raiz, 'error') || ($raiz->timed_out ?? false) !== false
            || ($raiz->_shards->failed ?? 0) !== 0) {
            return $this->retry('DataJud respondeu com erro, falha parcial ou estrutura desconhecida; ausência de processo não comprovada');
        }

        $pecas = $resposta->json('hits.hits');
        $total = $resposta->json('hits.total.value');
        if (! is_array($pecas) || ! array_is_list($pecas) || ! is_int($total) || $total < 0
            || $total < count($pecas)
            || ($pecas === [] && ($total !== 0 || $resposta->json('hits.total.relation') !== 'eq'))) {
            return $this->retry('DataJud respondeu em formato desconhecido ou com contagem incompatível; ausência de processo não comprovada');
        }

        if ($pecas === []) {
            return new RespostaProvider(
                'nao_encontrado',
                200,
                ['data' => [['pagina_atual' => 1, 'paginas' => 0, 'total_encontrado' => 0, 'fichas_truncadas' => 0, 'processos' => []]]],
                'O DataJud não tem este processo. ⚠️ A base do CNJ tem 2 a 4 semanas de atraso: processo recente pode ainda não ter entrado.',
                billable: false,
                price: 0.0,
            );
        }

        foreach ($pecas as $peca) {
            if (! is_array($peca) || ! is_array($peca['_source'] ?? null)) {
                return $this->retry('DataJud retornou uma peça sem estrutura reconhecida');
            }
        }

        return $this->sucesso($numero, $pecas, $total);
    }

    /**
     * Une as peças numa trilha só.
     *
     * @param  array<int, mixed>  $pecas
     */
    private function sucesso(string $numero, array $pecas, int $total): RespostaProvider
    {
        $movimentos = [];
        $pecasLidas = [];
        $maisRecente = null;

        foreach ($pecas as $peca) {
            $fonte = is_array($peca) ? ($peca['_source'] ?? []) : [];

            if (! is_array($fonte)) {
                continue;
            }

            $pecasLidas[] = array_filter([
                'grau' => $fonte['grau'] ?? null,
                'classe' => $fonte['classe']['nome'] ?? null,
                'orgao_julgador' => $fonte['orgaoJulgador']['nome'] ?? null,
                'movimentos' => count((array) ($fonte['movimentos'] ?? [])),
            ], fn ($v) => $v !== null);

            $atualizado = (string) ($fonte['dataHoraUltimaAtualizacao'] ?? '');

            if ($atualizado !== '' && ($maisRecente === null || $atualizado > $maisRecente)) {
                $maisRecente = $atualizado;
            }

            foreach ((array) ($fonte['movimentos'] ?? []) as $movimento) {
                if (! is_array($movimento)) {
                    continue;
                }

                $data = (string) ($movimento['dataHora'] ?? '');
                $nome = trim((string) ($movimento['nome'] ?? ''));

                if ($data === '' || $nome === '') {
                    continue;
                }

                // Chave de união: data+código+nome. O MESMO ato aparece em mais de uma peça quando
                // ela é remetida entre instâncias — unir sem chave duplicaria a trilha.
                $movimentos[$data.'|'.($movimento['codigo'] ?? '').'|'.$nome] = [
                    'data' => substr($data, 0, 10),
                    'texto' => $nome,
                    'grau' => $fonte['grau'] ?? null,
                ];
            }
        }

        krsort($movimentos);
        $lista = array_values($movimentos);

        /*
         * 🔴 O cabeçalho sai da peça de 1º GRAU, não da primeira que o índice devolveu.
         *
         * O Elasticsearch ordena por relevância, e no processo medido a primeira peça era o
         * `Recurso Especial` no gabinete da vice-presidência. Apresentar isso como "a classe do
         * processo" descreve o recurso, não a ação — o cliente que abriu uma Ação Civil Coletiva
         * em 1999 leria "Recurso Especial" como se fosse o processo dele. A originária é a de G1.
         */
        $primeira = $this->cabecalhoDe($pecas);

        return new RespostaProvider(
            'sucesso',
            200,
            ['data' => [[
                'pagina_atual' => 1,
                'paginas' => 1,
                'total_encontrado' => 1,
                'fichas_truncadas' => 0,
                'processos' => [array_filter([
                    // Com máscara: `12602823119998130024` não é número de processo para ninguém.
                    'numero_processo' => Processo::formatarNumero($numero),
                    'classe' => $primeira['classe']['nome'] ?? null,
                    'assunto' => $primeira['assuntos'][0]['nome'] ?? null,
                    'orgao_julgador' => $primeira['orgaoJulgador']['nome'] ?? null,
                    'data_distribuicao' => $this->dataDe($primeira['dataAjuizamento'] ?? null),
                    'movimentacoes' => $lista,
                    // As peças que formaram a trilha — é o que explica 699 movimentos num processo
                    // cuja tela do tribunal mostra 15.
                    'pecas' => $pecasLidas,
                    'total_pecas' => $total,
                    /*
                     * 🔴 O ATRASO, dito no dado e não só na doc. Sem isto a tela apresentaria uma
                     * trilha de três semanas atrás como se fosse de hoje — e o cliente concluiria
                     * que nada aconteceu desde então.
                     */
                    'atualizado_ate' => $maisRecente !== null ? substr($maisRecente, 0, 10) : null,
                    /*
                     * ⚠️ A ORDEM importa: `Carbon::parse($x)->diffInDays(now())`, do passado para
                     * agora. Escrito ao contrário o resultado vem NEGATIVO e o `max(0, …)` o
                     * transformava em `0` — a fonte anunciava "0 dias de atraso" sobre uma base de
                     * três semanas atrás, que é exatamente a mentira que este campo existe para
                     * impedir.
                     */
                    'defasagem_dias' => $maisRecente !== null
                        ? (int) \Illuminate\Support\Carbon::parse($maisRecente)->startOfDay()->diffInDays(now()->startOfDay())
                        : null,
                ], fn ($v) => $v !== null && $v !== [])],
            ]]],
            billable: false,
            price: 0.0,
        );
    }

    /**
     * A peça que descreve o PROCESSO, não o recurso: a de 1º grau quando existe.
     *
     * @param  array<int, mixed>  $pecas
     * @return array<string, mixed>
     */
    private function cabecalhoDe(array $pecas): array
    {
        foreach ($pecas as $peca) {
            $fonte = is_array($peca) ? ($peca['_source'] ?? []) : [];

            if (is_array($fonte) && strtoupper((string) ($fonte['grau'] ?? '')) === 'G1') {
                return $fonte;
            }
        }

        // Sem peça de 1º grau (processo que nasceu em instância superior, ou índice incompleto):
        // a primeira serve, e é melhor que devolver cabeçalho vazio.
        return is_array($pecas[0] ?? null) ? (array) ($pecas[0]['_source'] ?? []) : [];
    }

    /**
     * Data ISO do DataJud → `aaaa-mm-dd`.
     *
     * ⚠️ O formato varia: `2002-01-19T00:00:00.000Z` e `20240415193000` foram os dois vistos.
     * Cortar os 10 primeiros caracteres funciona no primeiro e produz `2024041519` no segundo —
     * um lixo que a tela mostraria como se fosse data.
     */
    private function dataDe(mixed $bruta): ?string
    {
        $texto = trim((string) $bruta);

        if ($texto === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto, $m)) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }

        if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $texto, $m)) {
            return $m[1].'-'.$m[2].'-'.$m[3];
        }

        return null;
    }

    /**
     * Índice do DataJud para o número CNJ (`api_publica_{alias}`).
     *
     * O alias é a sigla do tribunal em minúsculas — `tjmg`, `trf1`, `trt2`. Sai do segmento `J.TR`
     * do próprio número, que já é o que o `TribunalCnj` sabe traduzir.
     */
    private function aliasDoNumero(string $numero): ?string
    {
        $segmento = Processo::tribunalDoNumero($numero);

        if ($segmento === null) {
            return null;
        }

        $sigla = TribunalCnj::sigla($segmento);

        // `sigla()` devolve o PRÓPRIO segmento quando o tribunal não está catalogado (`8.99`), e
        // `api_publica_8.99` não existe. Sem esta guarda, tribunal desconhecido viraria uma chamada
        // certa de 404 — melhor dizer que não sabemos o índice.
        return $sigla !== $segmento && $sigla !== '' ? strtolower($sigla) : null;
    }

    private function erro(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('erro', 400, ['data' => []], $mensagem, billable: false, price: 0.0);
    }

    private function retry(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 502, ['data' => []], $mensagem, billable: false, price: 0.0);
    }
}
