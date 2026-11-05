<?php

namespace App\Services\Cadastro;

use App\Models\CadastroOpcao;
use Illuminate\Support\Facades\Cache;

/**
 * Vocabulário do formulário de cadastro — fonte única para a tela, para a validação do signup e
 * para o painel do admin.
 *
 * **Precedência:** o que o admin cadastrou em `cadastro_opcoes` vence; sem nada cadastrado para
 * aquele tipo, vale `config/cadastro.php`. É o mesmo arranjo do override de preços: o código
 * traz o padrão de fábrica e a operação ajusta sem deploy. Meio-termo não existe — se o admin
 * cadastrou UMA persona, a lista passa a ser só a dele, senão apagar uma opção do código seria
 * impossível pelo painel.
 *
 * O cache existe porque isto é lido em toda visita à tela pública. Toda escrita no painel chama
 * `esquecer()`.
 */
class CadastroOpcoesService
{
    private const CACHE_KEY = 'cadastro.opcoes.v1';

    private const CACHE_TTL = 3600;

    /**
     * Linhas do admin em memória — TODAS, ativas ou não.
     *
     * Filtrar por `ativo` aqui era o que fazia desativar a última opção de um tipo ressuscitar
     * a lista do código: a lista ficava vazia e o fallback entendia "o admin não mexeu nisso".
     * Quem decide o fallback é a EXISTÊNCIA de linhas do tipo (`assumiu()`); quem decide o que
     * a tela mostra é o filtro de ativas, aplicado em cada acessor.
     *
     * @return array<string, \Illuminate\Support\Collection<int, CadastroOpcao>>
     */
    private function tabela(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return CadastroOpcao::query()
                ->orderBy('ordem')
                ->orderBy('id')
                ->get()
                ->groupBy('tipo')
                ->map(fn ($grupo) => $grupo->values())
                ->all();
        });
    }

    /**
     * O admin assumiu este tipo? A partir da PRIMEIRA linha cadastrada, a lista inteira passa a
     * sair da tabela — inclusive quando todas estão desativadas, caso em que a lista fica vazia
     * de verdade em vez de voltar a mostrar o que o código traz.
     */
    private function assumiu(string $tipo): bool
    {
        return ($this->tabela()[$tipo] ?? collect())->isNotEmpty();
    }

    /** @return \Illuminate\Support\Collection<int, CadastroOpcao> */
    private function ativas(string $tipo): \Illuminate\Support\Collection
    {
        return ($this->tabela()[$tipo] ?? collect())->where('ativo', true)->values();
    }

    public function esquecer(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Personas oferecidas na etapa 1, na ordem da tela.
     *
     * @return array<int, array{slug: string, label: string, ajuda: ?string}>
     */
    public function personas(): array
    {
        $lista = $this->assumiu(CadastroOpcao::TIPO_PERSONA)
            ? $this->ativas(CadastroOpcao::TIPO_PERSONA)->map(fn (CadastroOpcao $o) => [
                'slug' => $o->slug,
                'label' => $o->label,
                'ajuda' => $o->ajuda,
            ])->all()
            : collect(config('cadastro.personas'))
                ->map(fn (array $p, string $slug) => ['slug' => $slug, 'label' => $p['label'], 'ajuda' => $p['ajuda'] ?? null])
                ->values()
                ->all();

        // Persona sem NENHUM objetivo ativo não vai para a tela: quem a escolhesse chegaria à
        // etapa 5 sem nada para marcar e não conseguiria criar conta, porque `objetivo_inicial`
        // é obrigatório. Acontece no intervalo entre criar a persona e cadastrar os objetivos
        // dela — o painel avisa, e aqui a tela pública simplesmente não a oferece.
        return array_values(array_filter($lista, fn (array $p) => $this->objetivos($p['slug']) !== []));
    }

    /**
     * Personas cadastradas que a tela pública NÃO está oferecendo por falta de objetivo ativo.
     * Existe para o painel conseguir dizer isso ao admin em vez de deixá-lo descobrir sozinho.
     *
     * @return array<int, string>
     */
    public function personasSemObjetivo(): array
    {
        if (! $this->assumiu(CadastroOpcao::TIPO_PERSONA)) {
            return [];
        }

        return $this->ativas(CadastroOpcao::TIPO_PERSONA)
            ->filter(fn (CadastroOpcao $o) => $this->objetivos($o->slug) === [])
            ->pluck('slug')
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    public function slugsDePersona(): array
    {
        return array_column($this->personas(), 'slug');
    }

    /**
     * Objetivos de uma persona, na ordem da tela.
     *
     * @return array<string, array{label: string, ajuda: ?string, destino: string}>
     */
    public function objetivos(string $persona): array
    {
        // Assumir é por PERSONA aqui: cadastrar objetivo para advogado não apaga a lista de
        // contador que ainda vem do código. Desativar todos os de uma persona deixa a persona
        // sem objetivo (e ela some da tela) em vez de reviver os do código.
        $daPersona = ($this->tabela()[CadastroOpcao::TIPO_OBJETIVO] ?? collect())->where('persona', $persona);

        if ($daPersona->isNotEmpty()) {
            return $daPersona->where('ativo', true)->mapWithKeys(fn (CadastroOpcao $o) => [$o->slug => array_filter([
                'label' => $o->label,
                'ajuda' => $o->ajuda,
                'destino' => $o->destino ?: '/app/dashboard',
                // Objetivo cadastrado pelo painel sem intenção nenhuma não entra em cartão: cai
                // na mesma lista de escape do "ainda estou explorando". `array_filter` tira a
                // chave em vez de deixá-la nula, para `objetivosSemIntencao()` ler os dois
                // mundos (painel e config) com o mesmo teste.
                'intencao' => $o->intencao,
            ], fn ($valor) => $valor !== null)])->all();
        }

        return config('cadastro.objetivos.'.$persona, []);
    }

    /**
     * Intenções da etapa 2 — o primeiro nível da pergunta, na ordem dos cartões.
     *
     * Vocabulário FECHADO, só do código: ao contrário de persona e objetivo, intenção não é
     * lista que a operação ajusta sem deploy, porque cada cartão precisa de desenho de ícone no
     * blade e de pelo menos um objetivo que caia nele.
     *
     * @return array<string, array{label: string, ajuda: string, icone: string, pergunta: string}>
     */
    public function intencoes(): array
    {
        return config('cadastro.intencoes', []);
    }

    /**
     * Subtipos que aparecem sob um cartão de intenção, na ordem da tela.
     *
     * Persona sem objetivo próprio naquela intenção recebe a UNIÃO das outras personas (primeiro
     * slug vence): cartão aberto e vazio seria beco sem saída — o contador que clica em
     * "Investigar alguém" tem de ver o que a investigação faz, mesmo sem objetivo de contador ali.
     *
     * @return array<string, array{label: string, ajuda: ?string, destino: string, intencao: string}>
     */
    public function objetivosDaIntencao(string $persona, string $intencao): array
    {
        $daPersona = $this->filtrarPorIntencao($this->objetivos($persona), $intencao);

        if ($daPersona !== []) {
            return $daPersona;
        }

        $uniao = [];
        foreach ($this->objetivosPorPersona() as $outros) {
            foreach ($this->filtrarPorIntencao($outros, $intencao) as $slug => $objetivo) {
                $uniao[$slug] ??= $objetivo;
            }
        }

        return $uniao;
    }

    /**
     * Subtipos de uma persona por intenção, prontos para a tela montar os cartões.
     *
     * @return array<string, array<string, array{label: string, ajuda: ?string, destino: string}>>
     */
    public function objetivosPorIntencao(string $persona): array
    {
        return collect($this->intencoes())
            ->map(fn (array $intencao, string $slug) => $this->objetivosDaIntencao($persona, $slug))
            ->filter(fn (array $objetivos) => $objetivos !== [])
            ->all();
    }

    /**
     * Objetivos que NÃO entram em cartão nenhum — a saída de escape da tela (hoje só "ainda
     * estou explorando"). A tela os renderiza como link discreto embaixo dos cartões.
     *
     * @return array<string, array{label: string, ajuda: ?string, destino: string}>
     */
    public function objetivosSemIntencao(string $persona): array
    {
        $daPersona = $this->filtrarSemIntencao($this->objetivos($persona));

        if ($daPersona !== []) {
            return $daPersona;
        }

        // Mesma união dos cartões: só 'outro' declara "ainda estou explorando", e as demais
        // personas herdam a saída. Sem isso, escolher um caminho seria obrigatório para quem
        // ainda não sabe o que vai fazer — e o cadastro é justamente onde ninguém sabe.
        $uniao = [];
        foreach ($this->objetivosPorPersona() as $outros) {
            foreach ($this->filtrarSemIntencao($outros) as $slug => $objetivo) {
                $uniao[$slug] ??= $objetivo;
            }
        }

        return $uniao;
    }

    /** @param  array<string, array<string, mixed>>  $objetivos */
    private function filtrarSemIntencao(array $objetivos): array
    {
        return array_filter(
            $objetivos,
            fn (array $objetivo) => ! isset($objetivo['intencao']) || $objetivo['intencao'] === '',
        );
    }

    /**
     * Primeiro subtipo de uma intenção — o que vale quando a pessoa escolhe o cartão e não toca
     * no segundo nível. Nunca bloqueamos o cadastro por causa do subtipo.
     */
    public function primeiroObjetivoDaIntencao(string $persona, string $intencao): ?string
    {
        return array_key_first($this->objetivosDaIntencao($persona, $intencao));
    }

    /** @param  array<string, array<string, mixed>>  $objetivos */
    private function filtrarPorIntencao(array $objetivos, string $intencao): array
    {
        return array_filter($objetivos, fn (array $objetivo) => ($objetivo['intencao'] ?? null) === $intencao);
    }

    /** Objetivos de todas as personas, para a tela (que renderiza um bloco por persona). */
    public function objetivosPorPersona(): array
    {
        return collect($this->slugsDePersona())
            ->mapWithKeys(fn (string $persona) => [$persona => $this->objetivos($persona)])
            ->filter(fn (array $opcoes) => $opcoes !== [])
            ->all();
    }

    /** Vocabulário aceito na validação do signup: todo slug de objetivo, de qualquer persona. */
    public function objetivosConhecidos(): array
    {
        return collect($this->objetivosPorPersona())
            ->flatMap(fn (array $opcoes) => array_keys($opcoes))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Destino pós-cadastro — WHITELIST.
     *
     * O cliente manda slug, nunca URL. Procura no vocabulário da persona e depois nos demais (o
     * mesmo slug aparece em mais de uma persona), e só devolve caminho relativo dentro de /app.
     * Qualquer outra coisa cai no dashboard: é isto que impede open redirect nesta ponta, mesmo
     * que alguém grave besteira na coluna `destino` pelo painel.
     */
    public function destino(string $persona, ?string $objetivo): string
    {
        $padrao = '/app/dashboard';

        if (! is_string($objetivo) || $objetivo === '') {
            // Cadastro v2 não pergunta objetivo: a persona leva ao PRIMEIRO objetivo dela — a
            // ordem da lista (config ou painel) passa a ser a decisão do destino padrão.
            $objetivo = array_key_first($this->objetivos($persona));
            if ($objetivo === null) {
                return $padrao;
            }
        }

        $mapa = $this->objetivosPorPersona();
        $destino = $mapa[$persona][$objetivo]['destino']
            ?? collect($mapa)->pluck($objetivo)->filter()->first()['destino']
            ?? null;

        if (! is_string($destino) || ! str_starts_with($destino, '/app/') || str_contains($destino, '//')) {
            return $padrao;
        }

        return $destino;
    }

    /** @return array<string, string> slug => rótulo */
    public function volumes(): array
    {
        return $this->listaSimples(CadastroOpcao::TIPO_VOLUME, 'cadastro.volumes');
    }

    /** @return array<string, string> slug => rótulo */
    public function faturamentos(): array
    {
        return $this->listaSimples(CadastroOpcao::TIPO_FATURAMENTO, 'cadastro.faturamento');
    }

    /** @return array<string, string> */
    private function listaSimples(string $tipo, string $chaveConfig): array
    {
        if ($this->assumiu($tipo)) {
            return $this->ativas($tipo)->mapWithKeys(fn (CadastroOpcao $o) => [$o->slug => $o->label])->all();
        }

        return config($chaveConfig, []);
    }

    /** Personas que respondem faturamento. Segue no código: é regra fiscal, não catálogo. */
    public function personasComFaturamento(): array
    {
        return config('cadastro.faturamento_personas', []);
    }

    /**
     * Slugs de `faturamento_personas` que não existem mais na lista de personas oferecida.
     *
     * A regra de quem responde faturamento mora no código (é fiscal), mas a lista de personas
     * virou editável: renomear uma persona no painel faz o faturamento parar de ser pedido em
     * silêncio, sem erro em lugar nenhum. O painel usa isto para mostrar o descasamento.
     *
     * @return array<int, string>
     */
    public function faturamentoPersonasOrfas(): array
    {
        return array_values(array_diff($this->personasComFaturamento(), $this->slugsDePersona()));
    }
}
