<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteAutoDescrita;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Contracts\FonteTetoDeRelacao;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\Egresso\Egresso;

/**
 * Base das consultas PROCESSUAIS sobre o e-SAJ, lidas por HTTP DIRETO do portal público.
 *
 * ## Por que ela existe, e por que substitui uma fonte paga
 *
 * O monitoramento processual pagava R$ 0,20 por varredura à InfoSimples e vendia DOIS tribunais.
 * Medição de 2026-09-01, mesmo processo (`0041913-62.2006.8.26.0224`) nas duas origens, contra a
 * fixture paga `tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json`:
 *
 * | | InfoSimples (R$ 0,20) | esta fonte (R$ 0,00) |
 * |---|---|---|
 * | classe · assunto · foro · vara · juiz · valor · distribuição · partes | ✅ | ✅ idêntico |
 * | movimentações | **5** | **105** |
 * | teor do ato | ✅ 1 ato (o que cabe na janela) | ✅ 8 atos |
 *
 * ⚠️ A linha do teor já esteve marcada ❌ para a InfoSimples, e era erro: o provedor embute
 * `"Teor do ato: …"` no próprio `movimento`, igual ao portal. A diferença é quantos atos entram.
 *
 * Não é troca de fonte boa por fonte barata: a gratuita entrega ESTRITAMENTE MAIS. O teto de 5 é
 * do endpoint do provedor, não do portal — é a limitação que o README do monitoramento chama de
 * "não amplia a janela de 5", e a razão de `possivel_lacuna` existir.
 *
 * ## O contrato é o MESMO da fonte paga, de propósito
 *
 * `EsajProvider` monta o `raw` no shape `data[0].processos[]` da InfoSimples, então
 * `ProcessosDeRelacaoSimples`, `PersistenciaProcessos` e o `TribunalRouter` funcionam sem uma
 * linha de mudança. Isso é o que torna a troca REVERSÍVEL: se o portal fechar, volta-se ao
 * provedor pago trocando o registro no `AppServiceProvider`, e nada acima percebe.
 *
 * ⚠️ **`pronta()` é por TRIBUNAL, não pela família.** Cada host de e-SAJ precisa do próprio smoke:
 * na medição de 2026-09-01, `esaj.tjba.jus.br` e `esaj.tjsc.jus.br` recusaram conexão e
 * `esaj.tjrn.jus.br` devolveu `403`. Uma fonte só fica pronta quando o portal dela está em
 * `consultas.providers.esaj.portais` E o tribunal está na lista de liberados. Sem isso, o
 * `TribunalRouter` venderia monitoramento de tribunal que nunca responde.
 *
 * ⚠️ **Convivência com a fonte paga do mesmo tribunal.** As duas declaram `8.26`. Quem desempata é
 * o `TribunalRouter`, que prefere fonte `pronta()` — e a ordem de registro no `AppServiceProvider`
 * decide entre duas prontas. Registrar esta ANTES da paga é o que faz a varredura sair de graça;
 * deixar a paga registrada atrás é a rede de segurança.
 */
abstract class EsajProcessosFonteBase implements Fonte, FonteAutoDescrita, FontePaginada, FonteProcessual, FonteSemComprovanteDaOrigem, FonteTetoDeRelacao
{
    use ProcessosDeRelacaoSimples {
        dadosProcessoDe as private dadosProcessoDeRelacaoSimples;
        chavesExtras as private chavesExtrasDeRelacaoSimples;
    }

    /** Chave do tribunal em `consultas.providers.esaj.portais` (ex.: `tjsp`). */
    abstract protected function tribunal(): string;

    /**
     * Estado por extenso COM a preposição, ex.: `de São Paulo`, `do Ceará`.
     *
     * A preposição entra aqui e não é montada porque ela muda com o estado (`de` Alagoas, `do`
     * Acre) e não há regra que a derive do nome — tentar derivar produziria "de Acre".
     */
    abstract protected function estadoPorExtenso(): string;

    /** `primeiro-grau` ou `segundo-grau` — decide `cpopg`/`cposg` no provider. */
    abstract protected function caderno(): string;

    /**
     * Toda esta família é PESQUISA processual — relação de processos por parte, sem número, sem
     * validade e sem fé pública. É o grupo que carrega o chip "Não é certidão".
     *
     * 🔴 Antes de 2026-09-02 nenhuma fonte e-SAJ estava em `consultas.fonte_etapa` e as três caíam
     * no default `'cadastrais'` — grupo errado, sem o chip, na vitrine e no Clearance.
     */
    public function grupoDaVitrine(): string
    {
        return 'processual';
    }

    /** `TJCE-1` / `TJSP-2`. Deriva do par que a fonte já declara — não há lista a manter. */
    public function siglaCurta(): string
    {
        return strtoupper($this->tribunal()).'-'.($this->caderno() === 'segundo-grau' ? '2' : '1');
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal de Justiça '.$this->estadoPorExtenso().' ('.strtoupper($this->tribunal()).')';
    }

    public function provider(): string
    {
        return 'esaj';
    }

    public function slug(): string
    {
        return sprintf('esaj/%s/%s', $this->tribunal(), $this->caderno());
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    /**
     * Os dois endereçamentos do portal, na ordem em que o motor os oferece.
     *
     * `processo` vence quando presente: endereçar UM processo é exato e não pagina, enquanto a
     * busca por documento traz a relação inteira da parte. `codigo`/`foro` são o par opaco do
     * e-SAJ — quando já os temos de uma varredura anterior, a ficha sai em UMA requisição em vez
     * de duas.
     */
    public function params(array $alvo): array
    {
        return array_filter([
            'processo' => preg_replace('/\D/', '', (string) ($alvo['processo'] ?? '')),
            'codigo' => (string) ($alvo['codigo'] ?? ''),
            'foro' => (string) ($alvo['foro'] ?? ''),
            'documento' => Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? '')),
            // Crua: quem conhece a grafia de cada portal é o provider (`App\Support\Oab`).
            'oab' => $this->aceitaBuscaPorOab() ? trim((string) ($alvo['oab'] ?? '')) : '',
            'pagina' => (int) ($alvo['pagina'] ?? 1),
            'acervo' => (string) ($alvo['acervo'] ?? ''),
            'somente_relacao' => ! empty($alvo['somente_relacao']) ? true : '',
            // Chave de acesso do eproc, quando o cliente forneceu. Ver `EsajProvider::porChaveNoEproc`.
            'eproc_chave' => (string) ($alvo['eproc_chave'] ?? ''),
            // Sistema para onde o processo migrou (`eproc`), quando o e-SAJ declarou a migração.
            // Ver `EsajProvider::consultar` e `App\Support\Monitoramento\MigracaoDeSistema`.
            'sistema' => (string) ($alvo['sistema'] ?? ''),
        ], fn ($v) => $v !== '' && $v !== null && $v !== 0);
    }

    /**
     * Fontes em que a relação POR OAB foi medida contra OAB real, em 2026-09-29 — ver
     * `docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md` §Busca por OAB.
     *
     * Lista fechada, e não "toda e-SAJ/eproc", porque o erro aqui é silencioso: o TJAM responde
     * "Não existem informações" para OAB ATIVA, e a filha com outro provider (Projudi, PJe 2.x)
     * não sabe o que fazer com o parâmetro. Entrar nesta lista exige medir.
     */
    private const BUSCA_POR_OAB_MEDIDA = [
        'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
        'tjce_esaj_primeiro_grau', 'tjac_esaj_primeiro_grau', 'tjal_esaj_primeiro_grau',
        'tjmg_eproc_primeiro_grau', 'tjsc_eproc_primeiro_grau', 'tjrj_eproc_primeiro_grau',
        // TJMS (2026-09-30), depois do captcha: 1º grau 62 processos para a 9223/MS (reCAPTCHA,
        // R$ 0,01 por página da relação), 2º grau 6, sem captcha.
        'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau',
        // eproc medido em 2026-10-01 (docs/provedores/{tjac,tjms,tjse}-eproc/smokes.md): AC003793 1.000
        // no TJAC 1º, MS011972 520 no TJMS 1º, MS005738 1 no TJMS 2º, SE008398 1.000 no TJSE 1º.
        // TJAC 2º não foi medido por OAB e fica de fora.
        'tjac_eproc_primeiro_grau', 'tjms_eproc_primeiro_grau', 'tjms_eproc_segundo_grau', 'tjse_eproc_primeiro_grau',
    ];

    public function aceitaBuscaPorOab(): bool
    {
        return in_array($this->chave(), self::BUSCA_POR_OAB_MEDIDA, true);
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /** Origem pública e gratuita: não há fatura do outro lado. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    /**
     * Pronta apenas quando o portal DESTE tribunal está configurado e o tribunal foi liberado.
     *
     * Duas travas e não uma: a configuração diz que sabemos o endereço, a liberação diz que
     * alguém mediu que ele responde. Host configurado sem smoke é exatamente como se vende
     * cobertura falsa.
     */
    public function pronta(): bool
    {
        $portal = config('consultas.providers.esaj.portais.'.$this->tribunal());

        // A config aceita as duas formas: string curta (tribunal que responde direto) e array
        // completo com `via_proxy` (tribunal que exige saída BR). Ler só a string faria toda fonte
        // que precisa de proxy nascer `pronta() === false` em silêncio — some do roteador sem
        // nenhum erro, que é o pior jeito de uma cobertura não existir.
        $url = is_array($portal) ? (string) ($portal['url'] ?? '') : (string) $portal;

        return $url !== ''
            && Egresso::pronto($this->chave())
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        if (($params['processo'] ?? '') !== '') {
            return true;
        }

        if (($params['documento'] ?? '') === '') {
            return false;
        }

        // 🔴 Portal já revelado CEGO para zero à esquerda sai da VENDA, não só do veredito.
        // O guard de 2026-09-11 consertou o que a fonte AFIRMA (INDETERMINADO, nunca "nada
        // consta"); isto conserta o que ela COBRA. Sem esta trava a fonte rodava, o provider
        // devolvia `sucesso` e `ProcessarConsultaJob::valorEstornavel()` — que só é somado nos
        // ramos que PULAM a fonte — nunca era chamado: R$ 1,00 por uma busca que a origem não
        // sabe fazer, para 34% dos participantes do cadastro.
        // Ver `EsajProvider::portalJaSeRevelouCego()` (lê o cache, não sonda) e
        // `docs/verticais/advocacia/conferencia-tribunais.md`.
        return ! $this->portalCegoParaEsteDocumento((string) $params['documento'], $alvo);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $params = $this->params($alvo);

        if (($params['documento'] ?? '') !== ''
            && $this->portalCegoParaEsteDocumento((string) $params['documento'], $alvo)) {
            return 'A 2ª instância deste tribunal não localiza partes cujo documento começa com zero, '
                .'conferido com um alvo de controle que tem acervo lá. Esta consulta não foi feita e '
                .'nada foi cobrado: use o número do processo ou o 1º grau.';
        }

        return 'A consulta processual precisa do número do processo ou do CPF/CNPJ da parte.';
    }

    /**
     * O par (este portal, este documento) está no buraco do zero à esquerda?
     *
     * Duas perguntas, e a ordem importa: a primeira é local e grátis (o documento começa com
     * zero?), a segunda consulta o veredito que o provider gravou. Inverter faria toda consulta
     * por número de processo tocar o cache sem necessidade.
     */
    private function portalCegoParaEsteDocumento(string $documento, array $alvo): bool
    {
        return str_starts_with($documento, '0')
            && app(\App\Services\Consultas\Providers\EsajProvider::class)
                ->portalJaSeRevelouCego($this->slugPara($alvo));
    }

    /** O e-SAJ endereça UM processo pelo número — medido em 2026-09-01, sem documento da parte. */
    public function aceitaNumeroProcesso(): bool
    {
        return true;
    }

    /**
     * E indexa por documento da parte: é o que torna a varredura por parte barata.
     *
     * Medido em 2026-09-01 no `cpopg`, com CPF e com CNPJ: o campo é o mesmo `DOCPARTE`, e o
     * portal declara no próprio tooltip que aceita "o número completo de algum documento de
     * qualquer parte do processo, por exemplo 012345678 (RG), 12345678901 (CPF)". CNPJ de parte
     * grande devolveu 1.000 processos, paginados de 25 em 25.
     *
     * ⚠️ **Só o 2º grau do TJSP sobrescreve para `false`**, e é medição: ver
     * `TjspEsajSegundoGrauFonte`. Não generalize — medido em 2026-09-02, os portais SAJ6 indexam
     * o 2º grau por documento (TJAM 1.857 · TJMS 783 · TJAL 456 · TJCE 431 · TJAC 10 num só CNPJ).
     * O TJSP é a exceção da família, não a regra dela.
     */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function chaveParamProcesso(): string
    {
        return 'processo';
    }

    public function chaveNumeroNoRegistro(): string
    {
        return 'processo';
    }

    /** Onde o `EsajProvider` põe a relação dentro do `data[0]`. */
    protected function chavesLista(): array
    {
        return ['processos'];
    }

    /**
     * As coleções do caso comum mais as três que só o portal entrega.
     *
     * `situacao` ("Extinto", "Cancelado", "Tramitação prioritária") e `tipo_incidente` ("Execução
     * de Sentença") vêm do cabeçalho e não têm campo próprio no acervo. `processo_principal` é o
     * feito de onde o incidente saiu — ⚠️ **não é apenso**: mapeá-lo para `apensado` faria
     * `VinculosProcesso` criar um vínculo `apensado_a` e a linha do tempo afirmar "Este processo
     * foi apensado a outro" sobre um cumprimento de sentença, que é falso.
     */
    protected function chavesExtras(): array
    {
        return array_merge($this->chavesExtrasDeRelacaoSimples(), [
            // Partes com o documento MASCARADO e os advogados, como a ficha do eproc publica — a
            // conferência de homônimo do índice por nome lê daqui (2026-10-02).
            'partes_documentos',
            'situacao',
            'tipo_incidente',
            'processo_principal',
            // 🔴 A DECLARAÇÃO DE JANELA da origem, e o motivo de ela ser persistida.
            //
            // O `cpopg` devolve o processo inteiro; a porta do eproc devolve os **10 últimos
            // eventos públicos** e o link "listar todos" leva à tela de LOGIN. Sem guardar o
            // sinal, as duas capturas ficam indistinguíveis no banco: uma trilha completa e uma
            // trilha decepada têm exatamente o mesmo formato, e a tela mostra as duas como se
            // fossem a história do processo.
            //
            // Medido no `4001147-48.2025.8.26.0347`: distribuído em 23/10/2025, evento mais antigo
            // visível em 02/07/2026 — **oito meses invisíveis**, e o próprio texto dos eventos cita
            // "Refer. ao Evento: 58" e "Complementar ao evento nº 65", ou seja, há pelo menos 68
            // eventos e enxergamos 10. Quem lê a tela sem esta declaração conclui "nada aconteceu".
            'janela_movimentacoes',
            // ⚠️ NÃO é o `janela_movimentacoes` acima, e a diferença decide o que a tela oferece:
            // aquele é janela estrutural do eproc (e liga a oferta da CHAVE do eproc), este diz que
            // NESTA captura a origem do e-SAJ não serviu a lista — na próxima pode servir.
            'movimentacoes_nao_servidas',
            // Os números do eproc: `maior` é o total de eventos do processo, `visiveis` o que a
            // porta pública mostrou. É o que troca "não sei o que falta" por "10 de 71".
            'eventos_janela',
            // 🔴 O processo SAIU desta origem: `{sistema, data}`, declarado pelo parser só quando a
            // transferência é o ato mais novo da trilha. É o que impede a tela de mostrar um feito
            // imóvel há meses como se nada tivesse acontecido (medido no TJAM em 06/11/2026: 12
            // meses de silêncio no e-SAJ contra 214 movimentações no DataJud).
            'sistema_migrado',
        ]);
    }

    /**
     * Igual ao caso comum, MENOS os polos: aqui quem diz o que é parte é o parser.
     *
     * 🔴 `ProcessosDeRelacaoSimples::chavesPolo()` é uma lista FIXA de 14 rótulos, e o e-SAJ nomeia
     * o polo pela classe processual — universo aberto. Censo de 43 fichas reais do TJSP em
     * 2026-09-01: 12 rótulos distintos, e **8 deles fora da lista** (`reqda`, `exectda`, `perito`,
     * `interesdo`, `terintcer`, `gestor`, `conftefato`, `conjuge`). O caso concreto que revelou
     * isto: no `1001136-51.2024.8.26.0009` a ré é `Telefonica Brasil S.A.` sob o rótulo `reqda` —
     * o parser lia, a fonte descartava, e o processo ficava gravado **sem polo passivo**. Defeito
     * silencioso: a tela mostra o processo, só que sem a outra parte.
     *
     * Por isso o registro carrega `partes_rotulos`, montado por quem leu a tabela de partes. Um
     * rótulo novo do tribunal passa a valer sozinho, sem edição em outro arquivo.
     *
     * @param  array<string, mixed>  $registro
     * @return array<string, mixed>
     */
    public function dadosProcessoDe(array $registro): array
    {
        $dados = $this->dadosProcessoDeRelacaoSimples($registro);

        $rotulos = array_filter(
            (array) ($registro['partes_rotulos'] ?? []),
            fn ($r) => is_string($r) && $r !== '',
        );

        if ($rotulos === []) {
            return $dados;
        }

        $polos = array_filter(
            array_intersect_key($registro, array_flip($rotulos)),
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );

        // `+` e não `array_merge`: o que a lista fixa já reconheceu permanece, e os rótulos que só
        // o parser conhece entram por cima do que faltava.
        $juntos = ($dados['polos'] ?? []) + $polos;

        return $juntos === [] ? $dados : ['polos' => $juntos] + $dados;
    }

    /**
     * Movimentações do registro, da mais nova para a mais antiga.
     *
     * Mesmo shape da fonte paga (`[{data: "dd/mm/aaaa", movimento: "texto"}]`) — o parser emite
     * assim justamente para esta conversão continuar valendo. A diferença é o VOLUME: aqui vem o
     * histórico inteiro, não uma janela de 5.
     *
     * `DataBr::parse` e não `Carbon::parse`: a origem manda `dd/mm/aaaa` e o Carbon lê
     * `03/08/2026` como 8 de março — data errada vira movimentação "nova" no diff, e alerta falso
     * num produto de prazo.
     *
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array
    {
        $movimentacoes = $registro['ultimas_movimentacoes'] ?? [];

        if (! is_array($movimentacoes)) {
            return [];
        }

        $saida = [];
        foreach ($movimentacoes as $movimentacao) {
            if (! is_array($movimentacao)) {
                continue;
            }

            $texto = trim((string) ($movimentacao['movimento'] ?? ''));
            $bruta = $movimentacao['data'] ?? null;
            $data = is_string($bruta) ? DataBr::parse($bruta) : null;

            if ($texto === '' || $data === null) {
                continue;
            }

            // `teor` e `evento` viajam ao lado do texto, NUNCA dentro dele: o hash de
            // deduplicação é `data|texto`, e concatenar o teor faria o mesmo ato nascer com
            // identidade diferente conforme a busca do documento tivesse dado certo.
            $saida[] = array_filter([
                'data' => $data->toDateString(),
                'texto' => $texto,
                'teor' => trim((string) ($movimentacao['teor'] ?? '')) ?: null,
                'evento' => $movimentacao['evento'] ?? null,
            ], fn ($v) => $v !== null);
        }

        return $saida;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_encontrado') {
            return $this->bloco([
                'status' => 'Negativa',
                'nada_consta' => true,
                'total_registros' => 0,
                'registros' => [],
                // Descritivo de propósito: não constar NESTE tribunal não afirma ausência de
                // processo no país. A cobertura é de um tribunal por fonte.
                // A origem pode ressalvar o próprio vazio (eproc do TJSP: "na base pública").
                'mensagem' => ($raw['data'][0]['ressalva_vazio'] ?? null)
                    ?: 'Nenhum processo localizado neste tribunal para o que foi consultado.',
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        if ($status !== 'sucesso' && ! ($raw['data'][0]['parcial'] ?? false)) {
            // retry/fatal/erro_participante ficam na trilha `_fontes_erro` do job.
            return [];
        }

        $data = $raw['data'][0] ?? [];

        if (($data['parcial'] ?? false) && ($data['processos'] ?? []) === []) {
            return $this->bloco([
                'status' => 'INDETERMINADO', 'nada_consta' => false, 'registros' => [],
                'acervos' => $data['acervos'] ?? [], 'relacao_parcial' => true,
                'mensagem' => 'Consulta parcial: pelo menos um acervo não pôde ser verificado. Não afirma ausência de processos.',
            ]);
        }

        // 🔴 O portal está cego para este documento (ver `EsajProvider::cegoParaZeroAEsquerda`):
        // sem veredito, nunca "nada consta". Dizer Negativa aqui seria afirmar ausência de processo
        // sobre uma busca que não foi feita — e era o que acontecia com 34% do nosso cadastro.
        if (($data['documento_nao_indexado'] ?? false) === true) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'nada_consta' => false,
                'total_registros' => 0,
                'registros' => [],
                'mensagem' => 'A 2ª instância deste tribunal não localiza partes cujo documento começa com zero, '
                    .'conferido no mesmo momento com um alvo de controle que tem acervo lá. Esta consulta NÃO afirma '
                    .'ausência de processos: use o número do processo ou o 1º grau.',
            ]);
        }

        $registros = $this->registrosDe($raw);
        // Linhas que a origem LISTOU para o documento e que o recorte por sistema/grau descartou.
        $noutroSistema = (int) ($data['relacao_outro_sistema'] ?? 0);

        // 🔴 A relação VEIO e não estava vazia — o tribunal conhece este documento; o que não há é
        // processo dele NESTE acervo (sistema/grau), porque os que existem correm em outro sistema
        // do mesmo tribunal. Negativa aqui afirmaria ausência sobre uma busca que deu resultado, e
        // era o que produzia a oscilação medida no TJBA em 06/11/2026: o mesmo CNPJ devolveu 4
        // processos numa chamada e "nada consta" na seguinte. Mesma regra do `documento_nao_indexado`
        // logo acima: sem veredito, nunca "nada consta".
        //
        // 🔴 O guard `$registros === []` não é decoração: desde 2026-11-07 o provider publica o
        // número também quando SOBRA processo no acervo desta fonte (medido no TJBA: o mesmo CNPJ
        // traz 24 linhas SAJPG e 3 SAJSG na MESMA relação). Sem ele, este `return` precoce jogaria
        // o positivo fora e devolveria INDETERMINADO com zero registros.
        if ($noutroSistema > 0 && $registros === []) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'nada_consta' => false,
                'total_registros' => 0,
                'registros' => [],
                'mensagem' => 'A relação deste tribunal traz '.$noutroSistema
                    .' processo(s) para o documento consultado, nenhum no acervo desta fonte, eles correm em '
                    .'outro sistema do mesmo tribunal. Esta consulta NÃO afirma ausência de processos: '
                    .'consulte a fonte do sistema correspondente.',
            ]);
        }

        $total = (int) ($data['total_encontrado'] ?? count($registros));
        $truncadas = (int) ($data['fichas_truncadas'] ?? 0);
        // Teto MEDIDO deste acervo (`teto_relacao` na config do portal). Sem teto declarado nada é
        // chamado de limitado — teto não se herda por parentesco entre tribunais.
        $teto = $this->tetoDaRelacao();
        $limitada = $teto !== null && $total >= $teto;

        return $this->bloco([
            'status' => $registros === [] ? 'Negativa' : 'Positiva',
            'nada_consta' => $registros === [],
            // ⚠️ `total_registros` é o que a ORIGEM declara, não o que coube nesta página. Contar
            // a página subdeclararia acervo grande (medido: 1.000 processos numa parte).
            'total_registros' => $total,
            'registros' => array_map(fn (array $r) => $this->linha($r), $registros),
            'tem_mais_paginas' => (int) ($data['paginas'] ?? 1) > (int) ($data['pagina_atual'] ?? 1),
            // Sem estes dois o `ExpansaoPaginasService` não consegue orçar: ele precisa saber
            // onde a relação parou e quantas páginas existem. Ficaram de fora até 2026-09-06 e o
            // efeito era mudo — o card dizia "493 na origem, 25 aqui" e não havia como pedir o
            // resto, porque `orcamento()` devolvia null.
            'pagina_atual' => max(1, (int) ($data['pagina_atual'] ?? 1)),
            'total_paginas' => max(1, (int) ($data['paginas'] ?? 1)),
            // Quantos processos já foram DETALHADOS (ficha aberta). Separado de `total_registros`,
            // que é o que a origem declara — a mesma divisão que o SIGEF faz com `total_recebidos`.
            'total_detalhados' => count($registros),
            'fichas_truncadas' => $truncadas,
            // 🔴 A relação bateu no CORTE da origem: o `total` acima é limite, não acervo.
            // Declarado no bloco para quem lê não precisar reinferir do número — é esta chave que
            // o `ResultadoDetalhePresenter` usa para o chip sair "2000+ processos" em vez de
            // "2000 processos", exatamente como o PJe desde 2026-09-11.
            // NÃO é `tem_mais_paginas`: acima do teto não existe continuação para comprar, e é
            // justamente o que `FonteTetoDeRelacao` desliga no `ExpansaoPaginasService`.
            'relacao_limitada' => $limitada,
            'relacao_parcial' => (bool) ($data['parcial'] ?? false),
            'acervos' => $data['acervos'] ?? [],
            // 🔴 Positivo com sobra: a MESMA relação trouxe linhas que este acervo não serve, e o
            // número delas é informação do cliente — "achei 24 aqui" sem dizer "e há 3 em outro
            // sistema deste tribunal" faz o recorte parecer o acervo inteiro. Vale só quando há
            // registro, porque sem registro o `return` precoce acima já respondeu INDETERMINADO.
            'relacao_outro_sistema' => $noutroSistema,
            'mensagem' => $this->mensagem($total, count($registros), $truncadas, $limitada)
                .($noutroSistema > 0 && $registros !== []
                    ? ' A mesma relação do tribunal traz ainda '.$noutroSistema
                        .' processo(s) deste documento fora do acervo desta fonte, em outro sistema ou grau dele;'
                        .' consulte a fonte correspondente para vê-los.'
                    : '')
                .(($data['parcial'] ?? false) ? ' Consulta parcial: os acervos têm paginação e desfechos próprios; esta página não conclui todos eles.' : ''),
            'consultado_em' => now()->toIso8601String(),
        ]);
    }

    /** O e-SAJ entrega 25 por página, no `cpopg` e no `cposg`. */
    public function paginasPorChamada(): int
    {
        return 25;
    }

    public function itemPaginadoSingular(): string
    {
        return 'processo';
    }

    public function itemPaginadoPlural(): string
    {
        return 'processos';
    }

    /**
     * `null`: o e-SAJ não tem teto próprio como a API do SIGEF (que para na página 5). Quem
     * limita aqui é o tamanho do acervo e o teto por execução do `ExpansaoPaginasService`.
     */
    public function paginaMaximaConsultavel(): ?int
    {
        return null;
    }

    /**
     * O teto de REGISTROS que este acervo devolve para uma busca — medido, nunca inferido.
     *
     * Vive na config do portal (`teto_relacao.{grau}`), ao lado da URL, porque é propriedade do
     * PORTAL e se descobre comparando dois alvos grandes: em 2026-09-12 o Itaú e o INSS, que não
     * têm nada a ver um com o outro, devolveram o MESMO número redondo no 1º grau de quatro
     * tribunais. Ausente = não medido, e aí nada trava. Ver {@see FonteTetoDeRelacao}.
     */
    public function tetoDaRelacao(): ?int
    {
        $portal = config('consultas.providers.esaj.portais.'.$this->tribunal());

        if (! is_array($portal)) {
            return null;
        }

        $teto = (int) (($portal['teto_relacao'] ?? [])[$this->caderno()] ?? 0);

        return $teto > 0 ? $teto : null;
    }

    /**
     * Mescla uma página nova no bloco já persistido.
     *
     * 🔴 `total_registros` NÃO é recontado: ele é o total que a ORIGEM declara (493 num CNPJ
     * grande), e sobrescrevê-lo com o que já se coletou subdeclararia o acervo justamente na
     * tela em que o usuário decide se compra mais páginas. Quem cresce é `total_detalhados`.
     * É a mesma divisão do SIGEF (`total_recebidos`), e o oposto do TJSP pago, cuja relação só
     * conta o que veio.
     *
     * A deduplicação é pelo número do processo porque o portal REORDENA entre chamadas — a
     * página 2 pedida depois pode repetir um item que já veio na 1.
     *
     * @param  array<string,mixed>  $bloco
     * @param  array<string,mixed>  $novo
     * @return array<string,mixed>
     */
    public function mesclarPagina(array $bloco, array $novo, int $pagina): array
    {
        $registros = (array) ($bloco['registros'] ?? []);

        $indice = [];
        foreach ($registros as $registro) {
            if (($id = $this->identidadeDaLinha((array) $registro)) !== '') {
                $indice[$id] = true;
            }
        }

        foreach ((array) ($novo['registros'] ?? []) as $registro) {
            $id = $this->identidadeDaLinha((array) $registro);

            if ($id !== '' && isset($indice[$id])) {
                continue;
            }

            if ($id !== '') {
                $indice[$id] = true;
            }

            $registros[] = $registro;
        }

        $coletadas = array_values(array_unique(array_merge(
            array_map('intval', (array) ($bloco['paginas_coletadas'] ?? [])),
            [(int) ($bloco['pagina_atual'] ?? 1), $pagina],
        )));
        sort($coletadas);

        $totalPaginas = max(1, (int) ($bloco['total_paginas'] ?? 1));
        $detalhados = count($registros);
        $totalOrigem = max((int) ($bloco['total_registros'] ?? 0), $detalhados);
        $completa = count($coletadas) >= $totalPaginas;

        $bloco['registros'] = $registros;
        $bloco['total_registros'] = $totalOrigem;
        $bloco['total_detalhados'] = $detalhados;
        $bloco['paginas_coletadas'] = $coletadas;
        $bloco['pagina_atual'] = $pagina;
        $bloco['tem_mais_paginas'] = ! $completa;
        $bloco['status'] = $detalhados === 0 ? 'Negativa' : 'Positiva';
        $bloco['nada_consta'] = $detalhados === 0;
        $bloco['mensagem'] = $this->mensagem($totalOrigem, $detalhados, (int) ($bloco['fichas_truncadas'] ?? 0));

        return $bloco;
    }

    /** Número do processo, só dígitos — a chave de dedup entre páginas. */
    private function identidadeDaLinha(array $registro): string
    {
        foreach (['processo', 'numero_processo'] as $campo) {
            $valor = trim((string) ($registro[$campo] ?? ''));

            if ($valor !== '') {
                return preg_replace('/\D/', '', $valor) ?: $valor;
            }
        }

        return '';
    }

    /**
     * Uma linha por processo, plana — o card lê `registros[]` sem aninhamento.
     *
     * ⚠️ Coluna nova aqui exige rótulo em `colunasComprovante()`: chave sem rótulo é descartada
     * em silêncio pelo presenter.
     *
     * @param  array<string, mixed>  $registro
     * @return array<string, string>
     */
    private function linha(array $registro): array
    {
        $movimentacoes = $this->movimentacoesDe($registro);
        $ultima = $movimentacoes[0] ?? null;

        // 🔴 `0` é uma AFIRMAÇÃO, e não pode ser feita sobre uma trilha que a origem não serviu.
        // O parser declara o caso em `janela_movimentacoes`; aqui a contagem dá lugar à frase, e a
        // última movimentação some em vez de sair vazia. Ver `ProcessoParser::serviuMovimentacoes`.
        $naoServida = ($registro['movimentacoes_nao_servidas'] ?? false) === true;

        return array_filter([
            'processo' => (string) ($registro['processo'] ?? ''),
            'classe' => (string) ($registro['classe'] ?? ''),
            'assunto' => (string) ($registro['assunto'] ?? ''),
            'foro' => (string) ($registro['foro'] ?? ''),
            'vara' => (string) ($registro['vara'] ?? ''),
            'valor_acao' => (string) ($registro['valor_acao'] ?? ''),
            'distribuicao' => (string) ($registro['distribuicao'] ?? ''),
            // 🔴 Quem é quem no processo, e o magistrado. Sem o polo, uma relação de 364 processos
            // não diz em nenhum deles se o alvo processa ou é processado — que é a pergunta que o
            // cliente faz. Conferido no TJAL em 2026-09-10: o portal mostra "Apelante:"/"Apelado:"
            // em cada linha da relação, e a nossa saía sem.
            'partes' => $this->partesDaLinha($registro),
            // 🔴 A parte CONSULTADA e o polo dela — o dado que responde "meu cliente processa ou é
            // processado?", que é a pergunta que faz alguém comprar a pesquisa.
            //
            // Vem da LINHA da relação, não da ficha: a ficha trunca a lista de partes atrás de um
            // "Mais", e por isso o alvo sumia. Conferido no portal em 2026-09-11 (conferência #2,
            // TJSP 2º grau): buscando o CNPJ do INSS, ele aparecia em 14 das 25 linhas — nas outras
            // 11 o cliente não achava o próprio alvo entre as partes. Hoje aparece nas 23 que a
            // origem publica; as 2 restantes ela deixa em branco, e nós também.
            'parte_consultada' => $this->parteConsultadaDaLinha($registro),
            // 🔴 O DESFECHO, e a quarta vez que esta lista branca perdeu dado já lido (antes: a
            // última movimentação, os apensos e o polo). "Remetido a Outro Tribunal" significa que
            // o recurso saiu do TJSP rumo ao STJ — sem isso o cliente vê um processo com cara de
            // vivo, com julgamento e petições, sem saber que ele mudou de casa.
            'situacao' => (string) ($registro['situacao'] ?? ''),
            // ⚠️ Campo PRÓPRIO, e só no 2º grau — de propósito. A 2ª instância não tem distribuição,
            // tem ingresso do recurso no tribunal; mapear um no outro faria o advogado ler data de
            // distribuição onde está data de recebimento. No 1º grau a `distribuicao` já vem da
            // ficha e é o dado certo, então aqui não se repete.
            'recebido_em' => $this->caderno() === 'segundo-grau' ? (string) ($registro['recebido_em'] ?? '') : '',
            // ⚠️ O parser lê `juizProcesso` e `relatorProcesso` na MESMA chave (`juiz`), porque a
            // ficha nomeia o campo conforme o grau. Aqui a chave se separa de novo: o presenter
            // tem rótulos distintos (`Juiz` / `Relator`), e chamar desembargador de juiz num card
            // de 2ª instância é errado na cara de quem entende do assunto — o advogado.
            'juiz' => $this->caderno() === 'segundo-grau' ? '' : (string) ($registro['juiz'] ?? ''),
            'relator' => $this->caderno() === 'segundo-grau' ? (string) ($registro['juiz'] ?? '') : '',
            // 🔴 Os três vínculos que a ficha conta de graça e a linha jogava fora. No lote 603
            // (2026-09-09) a ficha do TJSP trazia quatro apensos — um deles Incidente de
            // Desconsideração de Personalidade Jurídica — e o card saía sem citar nenhum: dado
            // pago sumindo entre o parser e a tela, como já tinha acontecido com a última
            // movimentação. São relações DIFERENTES e ficam em campos separados de propósito
            // (ver `chavesExtras()`): `processo_principal` não é apenso.
            'apensos' => $this->apensosDaLinha($registro),
            'apensado' => (string) ($registro['apensado'] ?? ''),
            'processo_principal' => (string) ($registro['processo_principal'] ?? ''),
            'ultima_movimentacao' => $ultima === null
                ? ''
                : $ultima['data'].' - '.mb_strimwidth($ultima['texto'], 0, 180, '…'),
            'total_movimentacoes' => $naoServida
                ? 'não servidas pela origem nesta consulta'
                : (string) count($movimentacoes),
        ], fn (string $v) => $v !== '');
    }

    /**
     * `Impetrado: Instituto Nacional do Seguro Social - Inss` — quem foi consultado, e em que polo.
     *
     * Sai vazia (e o `array_filter` da `linha()` a descarta) quando a origem não publica a parte
     * naquela linha: 2 dos 25 processos da página medida em 2026-09-11 vêm assim. **Silêncio da
     * origem é silêncio nosso** — preencher no chute seria o mesmo pecado do `total_movimentacoes`
     * afirmando `0` sobre trilha que o tribunal não serviu.
     *
     * @param  array<string, mixed>  $registro
     */
    private function parteConsultadaDaLinha(array $registro): string
    {
        $nome = trim((string) ($registro['parte_consultada'] ?? ''));

        if ($nome === '') {
            return '';
        }

        $polo = trim((string) ($registro['parte_consultada_polo'] ?? ''));

        return $polo === '' ? $nome : $polo.': '.$nome;
    }

    /**
     * As partes em UMA string: `Agravante: Fulano; Agravado: Sicrano`.
     *
     * 🔴 **Os rótulos vêm da ORIGEM, não de lista nossa.** O e-SAJ nomeia o polo pela classe
     * processual — `exeqte`/`reqdo` na execução fiscal, `apelante`/`apelado` na apelação,
     * `agravante`/`agravado` no agravo —, e é por isso que `ProcessoParser::partes()` guarda o
     * rótulo original e declara a lista em `partes_rotulos`. Nenhuma lista fixa cobre as classes
     * todas: `chavesPolo()` conhece só rótulos de 1º grau, e foi assim que a 2ª instância inteira
     * saiu sem partes até 2026-09-10.
     *
     * `chavesPolo()` fica de RESERVA, para payload que não declara os rótulos (o da fonte paga).
     *
     * @param  array<string, mixed>  $registro
     */
    private function partesDaLinha(array $registro): string
    {
        $rotulos = $registro['partes_rotulos'] ?? null;

        if (! is_array($rotulos) || $rotulos === []) {
            $rotulos = $this->chavesPolo();
        }

        $partes = [];

        foreach ($rotulos as $rotulo) {
            $nome = trim((string) ($registro[$rotulo] ?? ''));

            if ($nome === '' || ! is_string($rotulo)) {
                continue;
            }

            $partes[] = mb_strtoupper(mb_substr($rotulo, 0, 1)).mb_substr($rotulo, 1).': '.$nome;
        }

        // ⚠️ `; ` e não ` · ` pelo mesmo motivo dos apensos: o `_registro-estruturado.blade.php`
        // quebra a linha do card em ` · ` para montar a grade rótulo/valor.
        return implode('; ', $partes);
    }

    /**
     * Os apensos de um processo em UMA string: `2 (numero — classe; numero — classe)`.
     *
     * ⚠️ A CONTAGEM vem antes da lista porque a lista é truncada no mesmo teto do
     * `ultima_movimentacao` — com ela no fim, o corte esconderia justamente quantos são.
     *
     * ⚠️ O separador interno é `; ` e não ` · `: `_registro-estruturado.blade.php` quebra a linha
     * do card em ` · ` para montar a grade rótulo/valor, então um ` · ` aqui dentro faria cada
     * apenso virar um campo sem rótulo.
     *
     * @param  array<string, mixed>  $registro
     */
    private function apensosDaLinha(array $registro): string
    {
        $itens = [];

        foreach ((array) ($registro['apensos'] ?? []) as $apenso) {
            $apenso = (array) $apenso;
            $numero = trim((string) ($apenso['numero'] ?? ''));
            $classe = trim((string) ($apenso['classe'] ?? ''));

            if ($numero === '') {
                continue;
            }

            $itens[] = $classe === '' ? $numero : $numero.' - '.$classe;
        }

        return $itens === []
            ? ''
            : count($itens).' ('.mb_strimwidth(implode('; ', $itens), 0, 180, '…').')';
    }

    /** Frase que NÃO afirma um total que não temos, quando houve truncamento ou paginação. */
    private function mensagem(int $total, int $nesta, int $truncadas, bool $limitada = false): string
    {
        if ($total === 0) {
            return 'Nenhum processo localizado neste tribunal.';
        }

        // 🔴 Acima do teto a frase NÃO afirma contagem, e explica as duas coisas que o cliente vê:
        // o número ser um limite, e não haver páginas adicionais para pedir. A segunda metade é a
        // ponta que o PJe não tem — aqui a expansão paga existe e foi desligada de propósito, então
        // sem esta frase a ausência do botão se lê como defeito nosso.
        if ($limitada) {
            $frase = sprintf(
                'Este tribunal limita a busca a %d processos por consulta, e foi esse o corte aplicado: '
                .'o número não é o total do acervo, e a parte pode ter outros processos aqui. '
                .'Por isso não há páginas adicionais para pedir, quem corta é o tribunal, não a consulta.',
                $total,
            );

            if ($nesta < $total) {
                $frase .= sprintf(' %d detalhado(s) nesta consulta', $nesta)
                    .($truncadas > 0 ? sprintf('; %d ficha(s) não foram abertas nesta passagem.', $truncadas) : '.');
            }

            return $frase;
        }

        $frase = $total === $nesta
            ? sprintf('%d processo(s) localizado(s).', $total)
            : sprintf('%d processo(s) localizado(s) na origem; %d detalhado(s) nesta consulta.', $total, $nesta);

        return $truncadas > 0
            ? $frase.sprintf(' %d ficha(s) não foram abertas nesta passagem.', $truncadas)
            : $frase;
    }

    /**
     * O e-SAJ não emite documento — responde uma tela. O comprovante é nosso, com estas colunas.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'processo' => 'Processo',
            'classe' => 'Classe',
            'assunto' => 'Assunto',
            'foro' => 'Foro',
            'vara' => 'Vara',
            'valor_acao' => 'Valor da ação',
            'distribuicao' => 'Distribuição',
            'apensos' => 'Apensos',
            'apensado' => 'Apensado a',
            'processo_principal' => 'Processo principal',
            'ultima_movimentacao' => 'Última movimentação',
            'total_movimentacoes' => 'Movimentações',
            // Conferência #2 (2026-09-11): sem estes rótulos o comprovante provaria a consulta sem
            // mostrar QUEM foi consultado — e é o documento que o cliente guarda.
            'parte_consultada' => 'Parte consultada',
            'situacao' => 'Situação',
            'recebido_em' => 'Recebido em',
        ];
    }

    /** @param array<string, mixed> $dados */
    protected function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
