<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteAcervoHistorico;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\Contracts\FonteSemMovimentacoes;
use App\Services\Consultas\FonteRegistry;
use App\Support\Monitoramento\PessoasPorDocumento;
use App\Support\Monitoramento\SistemaProcessual;
use App\Support\Monitoramento\TribunalCnj;

/**
 * Resolve um número de processo CNJ até a `Fonte` capaz de consultá-lo.
 *
 * O mapa `J.TR => fonte` é montado varrendo o registry atrás de `FonteProcessual` — **não existe
 * lista hardcoded para manter**. Tribunal novo entra registrando a fonte no `AppServiceProvider`,
 * e o monitoramento passa a atendê-lo sem uma linha de código deste lado. É o que mantém a
 * expansão de cobertura (docs/produtos/monitoramento-processos/expansao-tribunais.md) desacoplada.
 *
 * **Cobertura NÃO é nacional.** No CATÁLOGO InfoSimples há 7 de 27 estaduais, 5 de 6 federais e
 * 22 de 24 TRTs, zero superiores (medido em 2026-07-31) — e desses, o que está VENDÁVEL é menos
 * ainda: só o TJSP (1º e 2º grau). Por isso a checagem de cobertura é obrigatória ANTES de
 * vender — cobrar R$ 15/mês por um processo que não se consegue consultar é o pior defeito
 * possível do produto. Quem barra é `motivoNaoCobre()`, em `MonitorarProcessoService::ativar`;
 * `cobre()` é o mesmo veredito em booleano.
 */
class TribunalRouter
{
    public function __construct(
        private FonteRegistry $registry,
    ) {}

    /**
     * Fonte que atende este número de processo, ou null se o tribunal não é coberto.
     *
     * `$grau` desempata entre fontes do mesmo tribunal (no TJSP, 1º e 2º grau são acervos
     * separados). Sem grau explícito, prefere a de 1º — é onde vive o volume.
     *
     * `$sistema` é o destino de migração já detectado no processo (`extras.migrado_para`).
     *
     * 🔴 **O NÚMERO decide o sistema onde o tribunal tem dois** (TJAC e TJMS: e-SAJ e eproc, com
     * acervos diferentes). Quem declara `FonteReconheceNumero` vai à frente nos números que
     * reconhece e sai da disputa pelos que não reconhece; o resto do critério (vendável primeiro,
     * grau) segue igual. Fonte que reconheceria mas está desligada cede ao e-SAJ — o comportamento
     * de antes da expansão. Spec: docs/produtos/monitoramento-processos/eproc-expansao-2026-10.md.
     *
     * Sem grau informado, a origem `0000` decide pelo 2º (`Processo::grauDoNumero`).
     */
    public function resolver(?string $numeroCnj, ?int $grau = null, ?string $sistema = null): ?FonteProcessual
    {
        $tribunal = Processo::tribunalDoNumero($numeroCnj);

        if ($tribunal === null) {
            return null;
        }

        $grau ??= Processo::grauDoNumero($numeroCnj);

        return $this->escolher($this->porNumero($this->fontesDe($tribunal), (string) $numeroCnj, $sistema), $grau ?? 1);
    }

    /**
     * O OUTRO sistema do mesmo tribunal+grau, para quem acabou de responder "não localizado".
     *
     * "Não está no e-SAJ" não é "não existe no tribunal": cada sistema só enxerga o próprio acervo.
     * Antes de afirmar ausência, pergunta-se à outra fonte vendável que lê o processo por número
     * — inclusive a que não "reconhece" o número, porque migração não detectada também acontece.
     */
    public function outroSistema(FonteProcessual $usada, ?string $numeroCnj, ?int $grau = null): ?FonteProcessual
    {
        return $this->outrosSistemas($usada, $numeroCnj, $grau)[0] ?? null;
    }

    /**
     * Todos os acervos atuais alternativos, sem repetir fontes nem incluir histórico.
     *
     * Quem declara NÃO reconhecer o número vai por último: ele continua na lista (migração não
     * detectada), mas a cadeia para no primeiro desfecho que não seja `nao_encontrado`, e o eproc
     * por número num acervo alheio só sabe responder `retry` — na frente, calaria o Projudi.
     */
    public function outrosSistemas(FonteProcessual $usada, ?string $numeroCnj, ?int $grau = null): array
    {
        $tribunal = Processo::tribunalDoNumero($numeroCnj);

        if ($tribunal === null) {
            return [];
        }
        $grau ??= Processo::grauDoNumero($numeroCnj);
        $alternativas = [];
        $grauIndefinidoBa = $tribunal === '8.05' && $grau === null;
        foreach ($this->fontesDe($tribunal) as $fonte) {
            if (! $fonte instanceof FonteAcervoHistorico
                && ($this->sistemasDiferentes($fonte, $usada)
                    || ($grauIndefinidoBa && $fonte->grausAtendidos() !== $usada->grausAtendidos()))
                && $fonte instanceof Fonte && $this->vendavel($fonte)
                && ($grauIndefinidoBa || in_array($grau ?? 1, $fonte->grausAtendidos(), true))
                && $fonte->aceitaNumeroProcesso()) {
                $alternativas[] = $fonte;
            }
        }

        $alheias = array_filter($alternativas, fn (FonteProcessual $f) => $f instanceof FonteReconheceNumero
            && ! $f->reconheceNumero((string) $numeroCnj));

        return [...array_values(array_diff_key($alternativas, $alheias)), ...array_values($alheias)];
    }

    /**
     * A fonte do OUTRO grau do mesmo tribunal e do mesmo sistema, para a varredura acompanhar o
     * processo que subiu em recurso (ou desceu para cumprimento) com o MESMO número.
     *
     * Medido em 2026-10-16 no TRT23 (`0000985-02.2024.5.23.0021`): o 1º grau parou em "remetidos os
     * autos" em 27/05 e o 2º grau andou até 14/10 — lendo só a fonte do grau gravado, o
     * monitoramento ficava cego para o recurso. "Mesmo sistema" é o mesmo `provider()`: o e-SAJ do
     * 1º grau tem irmã no e-SAJ do 2º, nunca na gêmea paga do mesmo tribunal. Fonte que já atende os
     * dois graus (TJMT, TRF1) não tem irmã — ela mesma lê os dois.
     */
    public function outroGrau(FonteProcessual $usada, ?string $numeroCnj, int $grauAtual): ?FonteProcessual
    {
        $tribunal = Processo::tribunalDoNumero($numeroCnj);

        if ($tribunal === null || count($usada->grausAtendidos()) !== 1 || ! $usada instanceof Fonte) {
            return null;
        }

        $alvo = $grauAtual === 1 ? 2 : 1;

        foreach ($this->fontesDe($tribunal) as $fonte) {
            if ($fonte !== $usada
                && ! $fonte instanceof FonteAcervoHistorico
                && $fonte->grausAtendidos() === [$alvo]
                && $fonte instanceof Fonte && $this->mesmoSistema($fonte, $usada)
                && $this->vendavel($fonte)
                && $fonte->aceitaNumeroProcesso()
                && (! $fonte instanceof FonteReconheceNumero || $fonte->reconheceNumero((string) $numeroCnj))) {
                return $fonte;
            }
        }

        return null;
    }

    /**
     * "Mesmo sistema" para ligar os graus: o mesmo `provider()` — ou as duas famílias de PJe lidas por
     * robô nosso (`pje_legado` = 1.x, `pje_consulta_publica` = 2.x), como no TRF3 desde 16/11/2026, em
     * que o 1º grau é 1.x e o 2º é 2.x. Lista explícita: gêmea paga nunca vira irmã de robô próprio.
     */
    private function mesmoSistema(Fonte $a, Fonte $b): bool
    {
        if ($a->provider() === $b->provider()) {
            return true;
        }
        $pje = ['pje_legado', 'pje_consulta_publica'];

        return in_array($a->provider(), $pje, true) && in_array($b->provider(), $pje, true);
    }

    /**
     * Os OUTROS acervos do destino que buscam por CPF/CNPJ, além de `$principal`.
     *
     * A vigilância da parte lê um acervo principal (paginado) e estes, porque e-SAJ e eproc do
     * mesmo tribunal são acervos diferentes: ler só um esconde metade do processo novo.
     *
     * @return list<FonteProcessual>
     */
    public function outrosAcervosPorDocumento(FonteProcessual $principal, string $tribunal, int $grau): array
    {
        return array_values(array_filter(
            $this->fontesPorDocumento(),
            fn (FonteProcessual $f) => $this->sistemasDiferentes($f, $principal)
                && in_array($tribunal, $f->tribunaisAtendidos(), true)
                && in_array($grau, $f->grausAtendidos(), true),
        ));
    }

    /**
     * As duas fontes leem ACERVOS diferentes — e não a mesma origem por dois caminhos?
     *
     * 🔴 Só o contrato diz isso. O TJSP tem o e-SAJ próprio E a gêmea paga da InfoSimples no mesmo
     * destino: mesmo acervo, e "o outro" ali seria uma chamada PAGA para responder o que já se sabe.
     * Por isso o outro sistema é quem declara `FonteReconheceNumero` com sistema diferente — ou o
     * e-SAJ (que não declara) diante de quem declara.
     */
    private function sistemasDiferentes(FonteProcessual $a, FonteProcessual $b): bool
    {
        $sa = $a instanceof FonteReconheceNumero ? $a->sistema() : null;
        $sb = $b instanceof FonteReconheceNumero ? $b->sistema() : null;

        return $sa !== $sb;
    }

    /**
     * O tribunal tem fonte VENDÁVEL deste sistema? Ex.: o eproc do TJAC, para ler o migrado.
     *
     * Vale também a fonte que não declara o contrato mas É o sistema pelo provider: o eproc do TJMG
     * fica com todo número que o PJe não reconhece (2026-10-23) e lê o `5…` migrado do PJe.
     */
    public function temFonteDoSistema(string $tribunal, string $sistema): bool
    {
        foreach ($this->fontesDe($tribunal) as $fonte) {
            $doSistema = $fonte instanceof FonteReconheceNumero
                ? $fonte->sistema() === $sistema
                : $fonte instanceof Fonte && $fonte->provider() === $sistema;

            if ($doSistema && $fonte instanceof Fonte && $this->vendavel($fonte)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A mesma escolha do `resolver()`, endereçada por tribunal+grau em vez de número CNJ.
     *
     * Existe separada porque a tela precisa PRECIFICAR a cobertura antes de haver processo
     * cadastrado: o preço da varredura depende de QUAL fonte atende o destino (robô próprio tem
     * escada por plano, a gêmea paga da InfoSimples não), e sem isto a única forma de descobrir a
     * fonte era inventar um número CNJ do tribunal.
     */
    public function fonteDoDestino(string $tribunal, int $grau): ?FonteProcessual
    {
        return $this->escolher($this->fontesDe($tribunal), $grau);
    }

    /**
     * Reordena as candidatas pelo que o NÚMERO diz: quem reconhece vai à frente, quem declara o
     * contrato e não reconhece sai, e quem não declara fica na ordem de registro.
     *
     * @param  list<FonteProcessual>  $candidatas
     * @return list<FonteProcessual>
     */
    private function porNumero(array $candidatas, string $numeroCnj, ?string $sistema): array
    {
        $donas = [];
        $demais = [];

        foreach ($candidatas as $fonte) {
            if (! $fonte instanceof FonteReconheceNumero) {
                $demais[] = $fonte;
            } elseif ($fonte->reconheceNumero($numeroCnj, $sistema)) {
                $donas[] = $fonte;
            }
        }

        return [...$donas, ...$demais];
    }

    /** @param  list<FonteProcessual>  $candidatas */
    private function escolher(array $candidatas, int $grau): ?FonteProcessual
    {
        if ($candidatas === []) {
            return null;
        }

        // Fonte VENDÁVEL primeiro. Um tribunal pode ter mais de uma fonte com acervos diferentes
        // e saúde diferente — no TJRJ, a `/processo` está bloqueada na origem (`600`) enquanto o
        // eproc responde `200`. Sem esta preferência, a ordem de registro decidia: o roteador
        // devolvia a bloqueada, a varredura via `pronta() === false` e pausava o processo por
        // "cobertura", com a fonte boa registrada e nunca chamada.
        foreach ([true, false] as $exigirPronta) {
            foreach ($candidatas as $fonte) {
                if ($exigirPronta && $fonte instanceof Fonte && ! $this->vendavel($fonte)) {
                    continue;
                }

                if (in_array($grau, $fonte->grausAtendidos(), true)) {
                    return $fonte;
                }
            }
        }

        // Grau pedido não atendido: devolve a primeira do tribunal em vez de null. Consultar o
        // grau errado ainda é melhor que declarar o tribunal descoberto — e o número CNJ não
        // carrega o grau, então `$grau` é sempre palpite do chamador.
        return $candidatas[0];
    }

    /**
     * O tribunal deste número é coberto E a fonte está vendável agora?
     *
     * **Delega a `motivoNaoCobre()` de propósito** — as duas respondem à mesma pergunta e já
     * chegaram a ter cópias separadas da regra. Quem barra a venda é `motivoNaoCobre()`
     * (`MonitorarProcessoService::ativar`), porque recusar precisa dizer o porquê; `cobre()` é o
     * atalho booleano para quem só precisa do sim/não. Divergir seria liberar cobrança num caso
     * que a tela recusa, ou o contrário.
     */
    public function cobre(?string $numeroCnj, ?int $grau = null): bool
    {
        return $this->motivoNaoCobre($numeroCnj, $grau) === null;
    }

    /** O destino tribunal+grau possui uma fonte vendável agora? */
    public function cobreDestino(string $tribunal, int $grau): bool
    {
        foreach ($this->fontesVendaveis() as $fonte) {
            if (! $fonte instanceof FonteAcervoHistorico
                && in_array($tribunal, $fonte->tribunaisAtendidos(), true)
                && in_array($grau, $fonte->grausAtendidos(), true)) {
                return true;
            }
        }

        return false;
    }

    /** O destino possui uma fonte vendável que aceita CPF/CNPJ, exigência da vigilância da parte? */
    public function cobreDestinoPorDocumento(string $tribunal, int $grau): bool
    {
        foreach ($this->fontesPorDocumento() as $fonte) {
            if (in_array($tribunal, $fonte->tribunaisAtendidos(), true)
                && in_array($grau, $fonte->grausAtendidos(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Motivo legível de não cobrir — para a tela dizer a verdade ao usuário em vez de um "não"
     * seco. Null quando cobre.
     */
    public function motivoNaoCobre(?string $numeroCnj, ?int $grau = null): ?string
    {
        if (Processo::tribunalDoNumero($numeroCnj) === null) {
            return 'Número de processo fora do padrão CNJ (20 dígitos).';
        }

        $fonte = $this->resolver($numeroCnj, $grau);

        if ($fonte === null) {
            return 'Ainda não monitoramos este tribunal. Avisamos assim que ele entrar.';
        }

        // Decisão comercial antes do `pronta()`: a origem responde, quem decidiu não vender fomos nós,
        // e a tela não pode culpar o tribunal por isso.
        if ($fonte instanceof Fonte && \App\Services\Advocacia\CatalogoFontesAvulsas::emManutencao($fonte->chave())) {
            return 'Este tribunal está fora de venda enquanto validamos a cobertura da consulta.';
        }

        if ($fonte instanceof Fonte && ! $fonte->pronta()) {
            return 'Este tribunal está temporariamente indisponível na origem.';
        }

        // A fonte acha o processo mas não lê os atos dele (TJPR, 2026-10-01): monitorar seria cobrar
        // por uma trilha que nunca chega. A busca por documento segue valendo.
        if ($fonte instanceof FonteAcervoHistorico) {
            return 'Esta origem permite consultar o histórico legado, mas não comprova atualização para acompanhamento.';
        }
        if ($fonte instanceof FonteSemMovimentacoes) {
            return 'Neste tribunal conseguimos encontrar o processo, mas ainda não lemos as movimentações. O acompanhamento estará disponível quando a leitura entrar.';
        }

        return null;
    }

    /**
     * Todos os segmentos `J.TR` cobertos e vendáveis agora.
     *
     * @return list<string>
     */
    public function tribunaisCobertos(): array
    {
        return array_column($this->coberturaDetalhada(), 'segmento');
    }

    /**
     * Cobertura pronta para exibição: um item por TRIBUNAL, com as instâncias realmente vendáveis.
     *
     * Agrupa por tribunal e faz a UNIÃO dos graus porque a relação é n:1 — no TJSP são duas fontes
     * (1º e 2º grau, acervos e cobranças separados) para o mesmo segmento `8.26`. A página precisa
     * dos dois eixos: contar tribunais é a promessa geográfica, listar instâncias é o que se
     * consegue de fato consultar.
     *
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>
     */
    public function coberturaDetalhada(): array
    {
        return $this->agruparPorTribunal(array_values(array_filter(
            $this->fontesVendaveis(),
            fn (FonteProcessual $f) => ! $f instanceof FonteSemMovimentacoes && ! $f instanceof FonteAcervoHistorico,
        )));
    }

    /**
     * Cobertura de quem endereça pela PARTE (CPF/CNPJ), não pelo número do processo.
     *
     * Nem toda fonte processual aceita documento: a unificada da Justiça do Trabalho
     * (`tribunal/trt/processo`) só aceita `grau` + `numero_processo` — mandar `cnpj` para lá devolve
     * `607` **cobrado**, sem processo nenhum. Ela existe no monitoramento porque lá o endereço é o
     * número que o usuário já cadastrou; num produto que parte do documento, ela é oferta falsa.
     *
     * Sem esta lista, `/app/vigilancia` vendia TRT2 a R$ 49/mês para uma varredura que nunca
     * poderia encontrar nada — o pior defeito possível numa feature cujo valor é avisar do processo
     * que o usuário não sabe que existe.
     *
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>}>
     */
    public function coberturaPorDocumento(): array
    {
        return $this->agruparPorTribunal($this->fontesPorDocumento(), porDocumento: true);
    }

    /**
     * Fontes vendáveis que aceitam busca por CPF/CNPJ.
     *
     * @return list<FonteProcessual>
     */
    public function fontesPorDocumento(): array
    {
        return array_values(array_filter(
            $this->fontesVendaveis(),
            fn (FonteProcessual $f) => $f->aceitaBuscaPorDocumento() && ! $f instanceof FonteAcervoHistorico,
        ));
    }

    /**
     * Com `porDocumento`, o selo do sistema ganha `nota` quando um grau dele devolve menos
     * documentos que o tribunal ("e-SAJ 1ª só CNPJ" no CE, onde o CPF do 1º grau sai pelo PJe).
     *
     * @param  list<FonteProcessual>  $fontes
     * @return list<array{segmento: string, sigla: string, descricao: string, graus: list<int>, sistemas: list<array{codigo: string, graus: list<int>, nota?: string}>}>
     */
    private function agruparPorTribunal(array $fontes, bool $porDocumento = false): array
    {
        $porTribunal = [];
        // Sistema do tribunal × graus, para o modal mostrar "e-SAJ 1ª e 2ª · eproc 1ª" no TJMS.
        // Fonte revendida entra pelo sistema que ela lê, nunca pelo fornecedor.
        $sistemas = [];
        // Só na busca por documento: PF/PJ que cada sistema × grau devolve, e o total do tribunal.
        $pessoas = [];
        $pessoasDoTribunal = [];

        foreach ($fontes as $fonte) {
            $devolve = $fonte instanceof Fonte ? PessoasPorDocumento::da($fonte) : [];
            foreach ($fonte->tribunaisAtendidos() as $segmento) {
                $pessoasDoTribunal[(string) $segmento] = array_merge($pessoasDoTribunal[(string) $segmento] ?? [], $devolve);
                foreach ($fonte->grausAtendidos() as $grau) {
                    $porTribunal[(string) $segmento][(int) $grau] = true;
                    foreach ($fonte instanceof Fonte ? SistemaProcessual::sistemasDaFonte($fonte) : [] as $sistema) {
                        $sistemas[(string) $segmento][$sistema][(int) $grau] = true;
                        $pessoas[(string) $segmento][$sistema][(int) $grau] = array_merge($pessoas[(string) $segmento][$sistema][(int) $grau] ?? [], $devolve);
                    }
                }
            }
        }

        ksort($porTribunal);

        $linhas = [];

        foreach ($porTribunal as $segmento => $graus) {
            $segmento = (string) $segmento;
            $graus = array_map('intval', array_keys($graus));
            sort($graus);

            $linhas[] = [
                'segmento' => $segmento,
                'sigla' => TribunalCnj::sigla($segmento),
                'descricao' => TribunalCnj::descricao($segmento),
                'graus' => $graus,
                'sistemas' => array_map(function (array $s) use ($porDocumento, $pessoas, $pessoasDoTribunal, $segmento) {
                    $nota = $porDocumento
                        ? PessoasPorDocumento::nota($pessoas[$segmento][$s['codigo']] ?? [], array_values(array_unique($pessoasDoTribunal[$segmento] ?? [])))
                        : null;

                    return $nota === null ? $s : $s + ['nota' => $nota];
                }, $this->ordenarSistemas($sistemas[$segmento] ?? [])),
            ];
        }

        return $linhas;
    }

    /**
     * Quem cobre mais graus primeiro; empate na ordem de `config('orgaos.sistemas')`.
     *
     * @param  array<string, array<int, true>>  $porSistema
     * @return list<array{codigo: string, graus: list<int>}>
     */
    private function ordenarSistemas(array $porSistema): array
    {
        $ordem = array_flip(array_keys((array) config('orgaos.sistemas', [])));
        $lista = [];
        foreach ($porSistema as $codigo => $graus) {
            $graus = array_map('intval', array_keys($graus));
            sort($graus);
            $lista[] = ['codigo' => (string) $codigo, 'graus' => $graus];
        }
        usort($lista, fn (array $a, array $b) => [count($b['graus']), $ordem[$a['codigo']] ?? 99]
            <=> [count($a['graus']), $ordem[$b['codigo']] ?? 99]);

        return $lista;
    }

    /**
     * Fontes processuais vendáveis AGORA — a oferta da busca por documento.
     *
     * Diferente de `tribunaisCobertos()`, que responde "que tribunais atendemos" em segmentos
     * `J.TR`: aqui o que interessa é a CHAMADA, e no mesmo tribunal ela pode ser mais de uma (no
     * TJSP, 1º e 2º grau são acervos separados, dois endpoints, duas cobranças). Quem escolhe
     * onde procurar precisa ver as duas.
     *
     * @return list<FonteProcessual>
     */
    public function fontesVendaveis(): array
    {
        return array_values(array_filter(
            $this->processuais(),
            fn (FonteProcessual $f) => $f instanceof Fonte && $this->vendavel($f),
        ));
    }

    /**
     * Vendável = pronta E fora da manutenção comercial.
     *
     * 🔴 Até 2026-09-11 o roteador olhava só o `pronta()`, e a manutenção comercial
     * (`advocacia.fontes_em_manutencao`) barrava apenas a consulta avulsa. Pôr o PJe em manutenção
     * tirava o card da vitrine e deixava o monitoramento e a vigilância da parte vendendo os mesmos
     * tribunais: a decisão de não vender valia num canal só. A pergunta é a MESMA do catálogo
     * (`CatalogoFontesAvulsas::emManutencao`), não uma cópia.
     *
     * ⚠️ Vale para VENDER, não para varrer: a segunda passada de `fonteDoDestino()` continua
     * devolvendo a fonte do tribunal, então processo já monitorado não fica órfão por decisão
     * comercial tomada depois da compra.
     */
    private function vendavel(Fonte $fonte): bool
    {
        return $fonte->pronta() && ! \App\Services\Advocacia\CatalogoFontesAvulsas::emManutencao($fonte->chave());
    }

    /** @return list<FonteProcessual> */
    private function fontesDe(string $tribunal): array
    {
        $encontradas = [];

        foreach ($this->processuais() as $fonte) {
            if (in_array($tribunal, $fonte->tribunaisAtendidos(), true)) {
                $encontradas[] = $fonte;
            }
        }

        return $encontradas;
    }

    /** @return list<FonteProcessual> */
    private function processuais(): array
    {
        return array_values(array_filter(
            $this->registry->todas(),
            fn (Fonte $f) => $f instanceof FonteProcessual,
        ));
    }
}
