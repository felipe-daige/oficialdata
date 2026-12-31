<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma investigação salva: o canvas onde a rede de um CPF/CNPJ é desenhada e trabalhada.
 *
 * 🔴 **`grafo` não guarda fato.** Guarda layout (posição, viewport), o que o usuário escondeu, as
 * notas, imagens, vínculos manuais, elementos removidos e os ids de nós mascarados que ele
 * escolheu ampliar. Essa escolha é uma
 * intenção, não o resultado: razão social, quadro societário, imóvel, vínculo e confiança são
 * re-derivados a cada abertura pelo `App\Services\Investigacao\GrafoService`.
 *
 * O motivo é o mesmo que governa o resto do produto: dado guardado envelhece calado. Uma sociedade
 * encerrada no mês seguinte continuaria desenhada como vigente, e o canvas afirmaria como atual o
 * que a origem já desmentiu.
 *
 * ⚠️ **A identidade declarada NÃO mora aqui.** "Este sócio mascarado é este CPF" é conhecimento
 * sobre uma pessoa, não arranjo de um quadro: mora em `identidades_declaradas`
 * (`App\Models\IdentidadeDeclarada`), com escopo de CONTA. Guardada no jsonb, ela morria junto com
 * a investigação — excluir e reabrir o mesmo documento obrigava a identificar a mesma pessoa de
 * novo, e um segundo quadro nunca aproveitava a resposta.
 *
 * Spec: docs/produtos/investigacao/README.md
 */
class Investigacao extends Model
{
    protected static function booted(): void
    {
        static::created(fn (self $caso) => \App\Support\TrilhaConta::registrarCaso(
            (int) $caso->user_id, (int) $caso->id, \App\Support\TrilhaConta::CASO_CRIADO,
        ));
    }

    public const ALVO_DOCUMENTO = 'documento';

    public const ALVO_CPF_MASCARADO = 'cpf_mascarado';

    /**
     * A diligência começou só pelo NOME de uma pessoa.
     *
     * É como o cliente costuma chegar: com a intimação, a inicial ou o nome dito no telefone — e
     * sem o cadastro. Enquanto o alvo é este, `alvo_documento` é NULO e o quadro tem uma raiz
     * provisória que não consulta, não cobra e não vira cadastro. Resolver a identidade é o passo
     * que troca `alvo_tipo` para `documento` e preenche a coluna; daí em diante a investigação é
     * indistinguível de uma que nasceu com o CPF na mão.
     */
    public const ALVO_NOME = 'nome';

    /**
     * Idem, para EMPRESA: só a razão social.
     *
     * 🔴 São duas constantes e não uma com um campo `tipo_pessoa` ao lado porque PF e PJ não
     * compartilham NADA no caminho de resolução: pessoa se resolve pelo bot (pago, devolve
     * candidatos com CPF e nascimento) e empresa se resolve na base da Receita (local, devolve
     * CNPJ inteiro). Uma coluna a mais guardaria a mesma informação que o `alvo_tipo` já carrega.
     */
    public const ALVO_RAZAO_SOCIAL = 'razao_social';

    /**
     * A diligência começou por um E-MAIL, um TELEFONE ou uma PLACA — a "ponta solta".
     *
     * É o endereço no cabeçalho da petição, o número que ligou, a placa anotada na porta do
     * condomínio: identificadores que aparecem no caso e não levam a documento nenhum. Enquanto o
     * alvo é um destes, `alvo_documento` é NULO, a semente mora em `alvo_semente` e o quadro tem
     * uma raiz provisória que não consulta, não cobra e não vira cadastro — a mesma mecânica do
     * alvo só-nome.
     *
     * 🔴 São três constantes e não uma com um campo `tipo` ao lado pela razão que separa
     * `ALVO_NOME` de `ALVO_RAZAO_SOCIAL`: cada uma resolve por um comando diferente, com preço,
     * formato de resposta e FORÇA DE INDÍCIO diferentes. A placa nomeia um proprietário no
     * registro do Detran; o e-mail devolve associações que a origem não explica. Uma coluna `tipo`
     * guardaria o mesmo que o `alvo_tipo` já carrega e apagaria essa diferença na leitura.
     */
    public const ALVO_EMAIL = 'email';

    public const ALVO_TELEFONE = 'telefone';

    public const ALVO_PLACA = 'placa';

    /** As três sementes, na ordem em que a tela as oferece. */
    public const ALVOS_SEMENTE = [self::ALVO_EMAIL, self::ALVO_TELEFONE, self::ALVO_PLACA];

    protected $table = 'investigacoes';

    protected $fillable = [
        'user_id',
        'alvo_cliente_id',
        'nome',
        'alvo_tipo',
        'alvo_documento',
        'alvo_nome',
        'alvo_nome_canonico',
        'alvo_semente',
        'alvo_confirmado_em',
        'finalidade_lgpd',
        'grafo',
    ];

    protected function casts(): array
    {
        return [
            'grafo' => 'array',
            'alvo_confirmado_em' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Cliente raiz guardado deliberadamente; relacionados da rede pertencem a ele. */
    public function alvoCliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'alvo_cliente_id');
    }

    public function scopeDoUsuario($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /** Arquivar só tira o caso da lista padrão: a marca mora no layout do painel e nada é apagado. */
    public function scopeNaoArquivados($query)
    {
        return $query->whereNotExists(fn ($q) => $q->from('investigacao_painel as arquivo')
            ->whereColumn('arquivo.investigacao_id', 'investigacoes.id')
            ->whereColumn('arquivo.user_id', 'investigacoes.user_id')
            ->whereRaw("jsonb_exists(arquivo.layout, 'arquivado')"));
    }

    /** O alvo é uma identidade provisória publicada pela RFB, nunca um cadastro de pessoa. */
    public function alvoEhCpfMascarado(): bool
    {
        return $this->alvo_tipo === self::ALVO_CPF_MASCARADO;
    }

    /** A diligência ainda não tem documento: só o nome/razão social que o usuário digitou. */
    public function alvoEhNome(): bool
    {
        return in_array($this->alvo_tipo, [self::ALVO_NOME, self::ALVO_RAZAO_SOCIAL], true);
    }

    /** A diligência nasceu de um contato ou de uma placa, e ainda não tem documento. */
    public function alvoEhSemente(): bool
    {
        return in_array($this->alvo_tipo, self::ALVOS_SEMENTE, true);
    }

    /**
     * A semente normalizada que abriu a diligência, ou `null` quando ela não nasceu de uma.
     *
     * Continua preenchida DEPOIS da promoção: é a proveniência do caso, não a chave dele.
     */
    public function sementeDoAlvo(): ?string
    {
        $semente = trim((string) $this->alvo_semente);

        return $semente !== '' ? $semente : null;
    }

    /**
     * Que tipo de identificador abriu a diligência — também DEPOIS da promoção.
     *
     * Promovido, o `alvo_tipo` vira `documento` e deixa de dizer se o caso começou por uma placa
     * ou por um telefone. A semente continua em `alvo_semente`, já normalizada pelo
     * `ComandoSkynet`, e o formato normalizado não é ambíguo: e-mail tem `@`, placa é
     * `AAA9A99`, o resto são os 10 ou 11 dígitos do telefone. Deduzir daqui evita uma coluna
     * que guardaria o que o próprio valor já diz.
     */
    public function tipoDaSemente(): ?string
    {
        if ($this->alvoEhSemente()) {
            return $this->alvo_tipo;
        }

        $semente = $this->sementeDoAlvo();

        return match (true) {
            $semente === null => null,
            str_contains($semente, '@') => self::ALVO_EMAIL,
            (bool) preg_match('/^[A-Z]{3}[0-9][0-9A-Z][0-9]{2}$/', $semente) => self::ALVO_PLACA,
            (bool) preg_match('/^\d{10,11}$/', $semente) => self::ALVO_TELEFONE,
            default => null,
        };
    }

    /** Rótulo humano da semente, para o título do quadro e a linha de proveniência do dossiê. */
    public function rotuloDaSemente(): ?string
    {
        return match ($this->tipoDaSemente()) {
            self::ALVO_EMAIL => 'E-mail',
            self::ALVO_TELEFONE => 'Telefone',
            self::ALVO_PLACA => 'Placa',
            default => null,
        };
    }

    /** Tipo de pessoa do alvo provisório, derivado do `alvo_tipo` — não há coluna para isso. */
    public function alvoTipoPessoa(): string
    {
        return match ($this->alvo_tipo) {
            self::ALVO_RAZAO_SOCIAL => 'PJ',
            // 🔴 As sementes respondem PF por DEFAULT, e isso é chute assumido, não conhecimento:
            // e-mail, telefone e placa pertencem a empresa com a mesma naturalidade que a pessoa —
            // a origem devolve os dois na MESMA chave (`CPF/CNPJ`). Quem decide de verdade é o
            // tamanho do documento que a resolução trouxer, e a partir da promoção é o `default`
            // abaixo que responde. Enquanto isso, PF é o palpite conservador: é o que faz a tela
            // exigir finalidade e tratar o caso como dado pessoal.
            self::ALVO_NOME, self::ALVO_CPF_MASCARADO,
            self::ALVO_EMAIL, self::ALVO_TELEFONE, self::ALVO_PLACA => 'PF',
            default => strlen((string) $this->alvo_documento) === 14 ? 'PJ' : 'PF',
        };
    }

    /**
     * O alvo tem um CPF/CNPJ inteiro?
     *
     * As duas formas provisórias (máscara e nome) respondem `false`, e é essa a pergunta que
     * governa cadastro, consulta e cobrança — nenhuma das três aceita alvo sem documento.
     */
    public function alvoTemDocumento(): bool
    {
        return $this->alvo_tipo === self::ALVO_DOCUMENTO
            && trim((string) $this->alvo_documento) !== '';
    }

    /** Nome imutável usado no casamento com o dump; `nome` continua sendo o título editável. */
    public function nomeDoAlvo(): string
    {
        return trim((string) ($this->alvo_nome ?: $this->nome));
    }

    /**
     * Nós mascarados que o usuário decidiu ampliar pelo dump local.
     *
     * O jsonb guarda só os ids determinísticos (`máscara + nome canônico`), nunca as empresas
     * encontradas. O `GrafoService` consulta o snapshot vigente de novo a cada abertura.
     *
     * @return list<string>
     */
    public function expansoesMascaradas(): array
    {
        return array_values(array_unique(array_filter(
            (array) (($this->grafo ?? [])['expansoes_mascaradas'] ?? []),
            fn ($id) => is_string($id) && preg_match('/^masc_[a-f0-9]{16}$/', $id) === 1,
        )));
    }

    /**
     * Expansões cujo risco de homônimo foi apresentado e aceito no modal novo.
     *
     * Separar da intenção é o que reabre para revisão as expansões antigas, gravadas antes de a
     * tela explicar que máscara + nome não identificam o CPF. Só ids ainda selecionados valem.
     *
     * @return list<string>
     */
    /**
     * Hubs de consulta que o usuário abriu no quadro.
     *
     * INTENÇÃO, nunca fato: o jsonb guarda só o id do hub. Fonte, data, status e lote são
     * rederivados de `consulta_resultados` a cada abertura — congelá-los faria o quadro afirmar
     * como recente uma consulta que envelheceu.
     *
     * @return list<string>
     */
    public function expansoesConsultas(): array
    {
        return array_values(array_unique(array_filter(
            (array) (($this->grafo ?? [])['expansoes_consultas'] ?? []),
            fn ($id) => is_string($id) && preg_match('/^cons_[a-f0-9]{14}$/', $id) === 1,
        )));
    }

    /**
     * Pastas de folhas que o usuário abriu no quadro (`Telefones · 10`, `Imóveis · 18`).
     *
     * Mesma natureza de `expansoesConsultas()`: só o id da pasta, que é INTENÇÃO de exibição.
     * Telefone, endereço e matrícula são rederivados a cada abertura — congelá-los faria o quadro
     * repetir um número que a fonte já corrigiu.
     *
     * @return list<string>
     */
    public function expansoesInformacoes(): array
    {
        return array_values(array_unique(array_filter(
            (array) (($this->grafo ?? [])['expansoes_informacoes'] ?? []),
            fn ($id) => is_string($id) && preg_match('/^grp_[a-f0-9]{14}$/', $id) === 1,
        )));
    }

    public function expansoesMascaradasConfirmadas(): array
    {
        $selecionadas = $this->expansoesMascaradas();

        return array_values(array_intersect($selecionadas, array_values(array_unique(array_filter(
            (array) (($this->grafo ?? [])['expansoes_mascaradas_confirmadas'] ?? []),
            fn ($id) => is_string($id) && preg_match('/^masc_[a-f0-9]{16}$/', $id) === 1,
        )))));
    }

    /**
     * Fontes do catálogo que o usuário fixou NESTE caso, além das que já vêm no painel do nó.
     *
     * O painel do nó nasce com uma lista curta e curada (`InvestigacaoController::EXPANSOES`);
     * quem precisa de mais escolhe no catálogo completo e a escolha vale para a diligência
     * inteira — não por nó, porque a pergunta ("que fontes eu uso neste caso?") é do caso.
     * Aqui só ficam as chaves; preço, estado e requisitos continuam saindo do
     * `CatalogoFontesAvulsas` a cada abertura.
     *
     * @return list<string>
     */
    public function fontesEscolhidas(): array
    {
        return array_values(array_unique(array_filter(
            (array) (($this->grafo ?? [])['catalogo_fontes'] ?? []),
            fn ($chave) => is_string($chave) && preg_match('/^[a-z0-9_]{2,60}$/', $chave) === 1,
        )));
    }

    /**
     * Finalidade LGPD declarada para esta diligência, ou `null` enquanto ninguém declarou.
     *
     * Salvar um CPF que apareceu no quadro exige esta declaração — a mesma exigência do
     * `ConsultaController::resolverAlvo`, só que feita UMA vez por investigação e herdada por
     * cada pessoa salva a partir dela (docs/produtos/investigacao/README.md §8).
     */
    public function finalidadeDeclarada(): ?string
    {
        $finalidade = trim((string) $this->finalidade_lgpd);

        return $finalidade !== '' ? $finalidade : null;
    }

    /**
     * Layout salvo, indexado pelo id do nó — a forma em que o `GrafoService` consome.
     *
     * @return array<string, array<string, mixed>>
     */
    public function layoutPorNo(): array
    {
        $mapa = [];

        foreach ((array) (($this->grafo ?? [])['nos'] ?? []) as $no) {
            if (is_array($no) && isset($no['id']) && is_string($no['id'])) {
                $mapa[$no['id']] = $no;
            }
        }

        return $mapa;
    }

    /** @return list<string> */
    public function nosRemovidos(): array
    {
        return $this->idsSalvos('nos_removidos');
    }

    /** @return list<string> */
    public function arestasRemovidas(): array
    {
        return $this->idsSalvos('arestas_removidas');
    }

    /**
     * Relações desenhadas pelo usuário. São anotações do caso, nunca fatos das fontes.
     *
     * @return list<array{id:string,de:string,para:string,rotulo:string}>
     */
    public function arestasManuais(): array
    {
        $arestas = [];

        foreach ((array) (($this->grafo ?? [])['arestas_manuais'] ?? []) as $aresta) {
            if (! is_array($aresta)
                || ! isset($aresta['id'], $aresta['de'], $aresta['para'])
                || ! is_string($aresta['id'])
                || ! is_string($aresta['de'])
                || ! is_string($aresta['para'])
                || preg_match('/^lnk_[A-Za-z0-9_-]+$/', $aresta['id']) !== 1
                || $aresta['de'] === $aresta['para']) {
                continue;
            }

            $arestas[] = [
                'id' => $aresta['id'],
                'de' => $aresta['de'],
                'para' => $aresta['para'],
                'rotulo' => trim((string) ($aresta['rotulo'] ?? '')) ?: 'Vínculo manual',
            ];
        }

        return $arestas;
    }

    /** @return list<string> */
    private function idsSalvos(string $chave): array
    {
        return array_values(array_unique(array_filter(
            (array) (($this->grafo ?? [])[$chave] ?? []),
            fn ($id) => is_string($id) && $id !== '' && mb_strlen($id) <= 80,
        )));
    }

    /** @return array{x: float, y: float, zoom: float, layout_version: int} */
    public function viewport(): array
    {
        $v = (array) (($this->grafo ?? [])['viewport'] ?? []);

        return [
            'x' => (float) ($v['x'] ?? 0),
            'y' => (float) ($v['y'] ?? 0),
            // Zoom 0 vindo de um payload corrompido faria a matriz de transform colapsar a tela
            // inteira num ponto, sem nada na interface explicando o branco.
            // Mesmo piso do `ZOOM_MIN` do canvas (0,10): quadro alto só cabe inteiro abaixo de
            // 0,25, e travar aqui em 0,25 desfazia o "enquadrar" no primeiro recarregamento.
            'zoom' => max(0.1, min(2.5, (float) ($v['zoom'] ?? 1) ?: 1)),
            'layout_version' => max(1, (int) ($v['layout_version'] ?? 1)),
        ];
    }
}
