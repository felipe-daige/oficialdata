<?php

namespace App\Services\Investigacao;

use App\Models\Alerta;
use App\Models\BemEncontrado;
use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\VigilanciaParte;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Investigacao\Cruzamento\CruzamentoFontesService;
use App\Services\PrivCpfDataService;
use App\Services\Rfb\NomeCanonico;
use App\Support\Bem;
use App\Support\DataBr;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\Uf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * O dossiê de UM nó do canvas: tudo que o acervo da conta já sabe sobre aquele documento, mais as
 * CORRELAÇÕES que só aparecem quando se olha o acervo inteiro de uma vez.
 *
 * O drawer de Informações respondia "o que existe salvo sobre este documento" — certidão, consulta,
 * bem, processo — cada bloco por si. A pergunta que fecha uma diligência é outra: **o que estes
 * registros dizem QUANDO POSTOS LADO A LADO**. Duas empresas do alvo no mesmo endereço, o mesmo
 * sócio em três quadros societários, o mesmo imóvel aparecendo em dois alvos da conta, o nome de
 * outro cadastro no polo contrário de um processo — nada disso está em nenhuma fonte: nasce do
 * cruzamento, e antes só existia se alguém abrisse quatro telas e lembrasse de comparar.
 *
 * 🔴 **Orçamento ZERO de chamada paga.** Tudo aqui é `select` no acervo do próprio usuário mais a
 * ficha pública de CNPJ que já está em cache (12h, gratuita). Abrir a ficha de um nó não pode
 * cobrar, e um dossiê que consulta origem ao abrir vira fan-out de emolumento no primeiro clique.
 *
 * 🔴 **Nada de identidade nova.** O CPF de sócio continua mascarado — a correlação de sócio
 * recorrente casa MÁSCARA + nome canônico, exatamente como `GrafoService`, e o que ela afirma é
 * "a mesma máscara e o mesmo nome se repetem", nunca "é a mesma pessoa". Ver README §2.
 *
 * ⚠️ **Correlação não é prova, e a tela diz isso.** Cada bloco viaja com `explica` e `nao_afirma`,
 * porque coincidência de endereço/data lida como conclusão é o que produz petição errada.
 *
 * Spec: docs/produtos/investigacao/README.md
 */
class DossieDoNo
{
    /** Tetos por bloco: o drawer é leitura rápida; o "abrir tudo" leva para a tela do assunto. */
    private const LIMITE_CONSULTAS = 8;

    private const LIMITE_BENS = 24;

    private const LIMITE_PROCESSOS = 12;

    private const LIMITE_CERTIDOES = 24;

    private const MOVIMENTACOES_POR_PROCESSO = 3;

    private const LIMITE_CORRELACAO = 8;

    /**
     * Janela da coincidência temporal, em dias. 180 é meio ano para cada lado da distribuição: o
     * prazo em que movimento societário e ação judicial ainda se leem como parte do mesmo enredo.
     */
    private const JANELA_DIAS = 180;

    /** Abreviaturas de polo que os tribunais publicam — a tela nunca deve exibir o código cru. */
    private const POLOS = [
        'reqte' => 'Requerente', 'reqdo' => 'Requerido', 'reqda' => 'Requerida',
        'autor' => 'Autor', 'autora' => 'Autora', 'reu' => 'Réu', 'ré' => 'Ré', 'rea' => 'Ré',
        'exeqte' => 'Exequente', 'exectdo' => 'Executado', 'exectda' => 'Executada',
        'apte' => 'Apelante', 'apdo' => 'Apelado', 'apda' => 'Apelada',
        'agvte' => 'Agravante', 'agvdo' => 'Agravado',
        'imptte' => 'Impetrante', 'imptdo' => 'Impetrado',
        'embte' => 'Embargante', 'embdo' => 'Embargado',
        'terceiro' => 'Terceiro interessado',
    ];

    public function __construct(
        private GrafoService $grafo,
        private FichaCadastralPublica $fichasPublicas,
        private ResultadoDetalhePresenter $detalheConsultas,
        private ArquivoUsuarioService $arquivos,
        private PrivCpfDataService $identidadesPf,
        private FichaPessoa $fichaPessoa,
    ) {}

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  bool  $comTetos  🔴 `false` para o RELATÓRIO. Os tetos desta classe existem para um
     *                          drawer de 380 px — no papel eles cortam acervo em silêncio: a ficha
     *                          da investigação 20 imprimia "24 bens" no cabeçalho enquanto o total
     *                          do caso dizia 47, e ninguém que lesse o PDF saberia dos 23 que
     *                          faltavam. Mesma correção que as movimentações já tinham recebido em
     *                          `DossieExport::movimentacoesDoDossie()`, agora na origem.
     */
    public function paraDocumento(int $userId, string $documento, bool $comTetos = true): array
    {
        $documento = Documento::normalizar($documento) ?? '';
        $normalizado = fn (string $coluna) => Documento::sqlChave($coluna);

        $clientes = Cliente::where('user_id', $userId)
            ->whereRaw($normalizado('documento').' = ?', [$documento])
            ->get(['id', 'nome', 'nome_fantasia', 'razao_social', 'tipo_pessoa', 'is_empresa_propria',
                'telefone', 'email', 'endereco', 'numero', 'complemento', 'bairro', 'municipio', 'uf', 'cep', 'origem_ref']);

        $participantes = Participante::where('user_id', $userId)
            ->whereRaw($normalizado('documento').' = ?', [$documento])
            ->get(['id', 'razao_social', 'nome_fantasia', 'telefone', 'endereco', 'numero', 'complemento',
                'bairro', 'municipio', 'uf', 'cep', 'origem_ref']);

        $clienteIds = $clientes->pluck('id')->all();
        $participanteIds = $participantes->pluck('id')->all();
        $temAlvo = $clienteIds !== [] || $participanteIds !== [];

        $porAlvo = function ($query) use ($clienteIds, $participanteIds) {
            return $query->where(function ($alvos) use ($clienteIds, $participanteIds) {
                if ($clienteIds !== []) {
                    $alvos->whereIn('cliente_id', $clienteIds);
                }

                if ($participanteIds !== []) {
                    $clienteIds !== []
                        ? $alvos->orWhereIn('participante_id', $participanteIds)
                        : $alvos->whereIn('participante_id', $participanteIds);
                }
            });
        };

        $relacoes = $clientes->map(fn (Cliente $cliente) => [
            'tipo' => $cliente->is_empresa_propria ? 'Empresa própria' : 'Cliente',
            'nome' => $cliente->nomeExibicao() ?: '#'.$cliente->id,
        ])->concat($participantes->map(fn (Participante $participante) => [
            'tipo' => 'Participante',
            'nome' => $participante->razao_social ?: '#'.$participante->id,
        ]))->values();

        $bensDoAlvo = BemEncontrado::doUsuario($userId)
            ->where('alvo_documento', $documento)
            ->orderByDesc('consultado_em')
            ->get();

        $processos = $temAlvo
            ? $porAlvo(Processo::where('user_id', $userId))
                ->orderByDesc('ultima_vez_visto_em')
                ->get()
            : collect();

        $consultas = $this->consultas($userId, $temAlvo, $porAlvo, $comTetos ? self::LIMITE_CONSULTAS : null);
        $movimentacoes = $this->movimentacoes($comTetos ? $processos->take(self::LIMITE_PROCESSOS) : $processos);

        return [
            'documento_formatado' => $this->grafo->documentoFormatado($documento),
            'ficha_cadastral' => strlen($documento) === 14
                ? $this->fichasPublicas->paraDossie($this->fichasPublicas->consultar($documento))
                : null,
            'identidade' => strlen($documento) === 11 ? $this->identidadePf($documento) : null,
            'ficha_pessoa' => strlen($documento) === 11 ? $this->fichaPessoa->paraDocumento($userId, $documento) : null,
            'relacoes' => $relacoes,
            'ficha_editavel' => $this->fichaEditavel($documento, $clientes->first(), $participantes->first()),
            'consultas' => $consultas['itens'],
            'bens' => $this->bens($bensDoAlvo, $comTetos && strlen($documento) !== 11 ? self::LIMITE_BENS : null),
            'certidoes' => $this->certidoes($userId, $documento, $normalizado, $comTetos ? self::LIMITE_CERTIDOES : null),
            'certidoes_pendentes' => $this->certidoesPendentes($userId, $documento, $normalizado),
            'processos' => $this->processos($processos, $clientes, $participantes, $comTetos ? self::LIMITE_PROCESSOS : null),
            'movimentacoes' => $movimentacoes,
            'correlacoes' => $this->correlacoes(
                $userId,
                $documento,
                $bensDoAlvo,
                $processos,
                $clientes,
                $participantes,
            ),
            'sinais' => $this->sinais($userId, $temAlvo, $porAlvo, $processos, $participanteIds),
            'cruzamento' => $this->cruzamento($temAlvo, $porAlvo),
            'gasto' => $this->grafo->gastoDoDocumento($userId, $documento),
            'totais' => [
                'consultas' => $consultas['total'],
                'bens' => $bensDoAlvo->count(),
                'processos' => $processos->count(),
            ],
        ];
    }

    /**
     * Cruzamento de fontes do alvo: corrobora átomos (endereço, telefone) por nº de
     * fontes e aponta divergência de identidade. Leitura pura sobre os
     * `resultado_dados` já comprados (keyed por chave de fonte). Não consulta, não cobra.
     *
     * @return array{multi: list<array>, identidade: list<array>}
     */
    private function cruzamento(bool $temAlvo, callable $porAlvo): array
    {
        if (! $temAlvo) {
            return ['multi' => [], 'identidade' => []];
        }

        $linhas = $porAlvo(ConsultaResultado::query())
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->orderByDesc('consultado_em')
            ->limit(self::LIMITE_CONSULTAS)
            ->get(['id', 'cliente_id', 'participante_id', 'resultado_dados']);

        $resultados = [];
        foreach ($linhas as $linha) {
            foreach ((array) ($linha->resultado_dados ?? []) as $chave => $bloco) {
                if (is_array($bloco)) {
                    $resultados[] = ['chave' => (string) $chave, 'resultado' => $bloco];
                }
            }
        }

        return (new CruzamentoFontesService)->cruzar($resultados);
    }

    // ── Identidade ──────────────────────────────────────────────────────────────

    /**
     * Valores atuais da ficha para o formulário do drawer (`EditarFichaDoNo`). `null` quando o
     * documento não está no cadastro: não há ficha para editar antes de guardar o nó. O cliente vem
     * primeiro porque é a ficha que organiza o caso.
     *
     * @return array<string, mixed>|null
     */
    private function fichaEditavel(string $documento, ?Cliente $cliente, ?Participante $participante): ?array
    {
        $ficha = $cliente ?? $participante;

        if ($ficha === null) {
            return null;
        }

        $pf = strlen($documento) === 11;
        $nome = $ficha instanceof Cliente
            ? ($pf ? ($ficha->nome ?: $ficha->razao_social) : ($ficha->razao_social ?: $ficha->nome))
            : $ficha->razao_social;

        $valores = [
            'pf' => $pf,
            'tem_email' => $ficha instanceof Cliente,
            'nome' => $nome,
            'nome_fantasia' => $pf ? null : $ficha->nome_fantasia,
            'telefone' => $ficha->telefone,
            'email' => $ficha instanceof Cliente ? $ficha->email : null,
            'cep' => $ficha->cep,
            'endereco' => $ficha->endereco,
            'numero' => $ficha->numero,
            'complemento' => $ficha->complemento,
            'bairro' => $ficha->bairro,
            'municipio' => $ficha->municipio,
            'uf' => $ficha->uf,
        ];

        if ($pf) {
            $perfil = $this->identidadesPf->identidadeConhecida($documento);
            $nascimento = data_get($ficha->origem_ref, 'identidade.uf_nascimento');
            if (is_array($nascimento) && ! empty($nascimento['informado_em'])) {
                $nascimento['informado_em_formatado'] = Carbon::parse($nascimento['informado_em'])
                    ->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i').' (Brasília)';
            }
            $valores += [
                'birthdate' => ($perfil['birthdate'] ?? '') ?: null,
                'nome_mae' => ($perfil['nome_mae'] ?? '') ?: null,
                'uf_nascimento' => ($nascimento['uf'] ?? $perfil['uf_nascimento'] ?? '') ?: null,
                'uf_nascimento_registro' => $nascimento,
                'ufs_disponiveis' => Uf::NOMES,
            ];
        }

        return $valores;
    }

    /**
     * A ficha da PESSOA — o lado que faltava.
     *
     * O dossiê abria ficha só para CNPJ (a leitura gratuita da Minha Receita) e um nó de PF exibia
     * apenas o que o card já mostrava, mesmo com a `cadastro_pf` paga e arquivada. Aqui não há
     * chamada nova: é o perfil durável de CPF que a consulta anterior gravou.
     *
     * @return array{itens: list<array{label: string, valor: string}>, origem: string}|null
     */
    private function identidadePf(string $documento): ?array
    {
        $identidade = $this->identidadesPf->identidadeConhecida($documento);

        if ($identidade === []) {
            return null;
        }

        // As chaves são as de `identidadeConhecida()`: `nome` já vem do `nome_oficial` quando a
        // consulta o resolveu, e cai no nome do cadastro quando não. Título de eleitor e nome do
        // pai ficam de fora — o dossiê responde "quem é", não devolve o cadastro inteiro.
        $mapa = [
            'nome' => 'Nome na Receita',
            'birthdate' => 'Nascimento',
            'nome_mae' => 'Nome da mãe',
            'uf_nascimento' => 'UF de nascimento',
            'uf' => 'UF',
        ];

        $itens = [];

        foreach ($mapa as $chave => $label) {
            $valor = trim((string) ($identidade[$chave] ?? ''));

            if ($valor === '') {
                continue;
            }

            if ($chave === 'birthdate') {
                $valor = (string) (DataBr::formatar($valor) ?? $valor);
            }

            $itens[] = ['label' => $label, 'valor' => $valor];
        }

        return $itens === [] ? null : [
            'itens' => $itens,
            'origem' => 'Consulta cadastral de CPF já paga por esta conta',
        ];
    }

    // ── Blocos do acervo ────────────────────────────────────────────────────────

    /**
     * @return array{itens: \Illuminate\Support\Collection<int, array<string, mixed>>, total: int}
     */
    private function consultas(int $userId, bool $temAlvo, callable $porAlvo, ?int $teto): array
    {
        if (! $temAlvo) {
            return ['itens' => collect(), 'total' => 0];
        }

        $total = $porAlvo(ConsultaResultado::query())->count();

        $resultados = $porAlvo(ConsultaResultado::with([
            'lote:id,user_id,fontes_selecionadas',
            'participante:id,documento',
            'cliente:id,documento',
        ]))
            ->orderByDesc('consultado_em')
            ->when($teto !== null, fn ($query) => $query->limit($teto))
            ->get();

        $itens = $resultados->map(function (ConsultaResultado $resultado) {
            $fontes = array_values(array_filter(
                (array) ($resultado->lote?->fontes_selecionadas ?? []),
                fn ($chave) => is_string($chave) && $chave !== '',
            ));

            return [
                'status' => $resultado->status,
                'consultado_em' => $resultado->consultado_em?->format('d/m/Y H:i'),
                // ⚠️ Idade é PISO DE ATENÇÃO, nunca vencimento: uma certidão tem validade, um
                // cadastro não. Quem decide reconsultar é quem lê — ver README §14.1.5.
                'idade_dias' => $resultado->consultado_em?->diffInDays(now()),
                // A chave continua no contrato para identificação técnica, mas a tela
                // nunca deve obrigar o usuário a decifrar o slug interno.
                'fontes' => $fontes,
                'fontes_nomes' => array_map(
                    fn (string $chave) => NomeFonte::de($chave) ?? $chave,
                    $fontes,
                ),
                'resultados' => $resultado->isSucesso()
                    ? collect($this->detalheConsultas->blocos($resultado))
                        ->map(fn (array $bloco) => $this->resultadoCompacto($resultado, $bloco))
                        ->values()
                    : collect(),
            ];
        })->values();

        return ['itens' => $itens, 'total' => $total];
    }

    /**
     * Recorte legível do bloco canônico para o quadro estreito. O lote continua sendo o detalhe
     * completo; aqui entram os primeiros fatos e listas suficientes para responder "o que veio?".
     *
     * @param  array<string, mixed>  $bloco
     * @return array<string, mixed>
     */
    private function resultadoCompacto(ConsultaResultado $resultado, array $bloco): array
    {
        $badge = is_array($bloco['badge'] ?? null) ? $bloco['badge'] : [];
        $hex = (string) ($badge['hex'] ?? '#1e4679');
        if (! preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
            $hex = '#1e4679';
        }

        $comprovanteUrl = is_string($bloco['comprovante_url'] ?? null)
            ? $bloco['comprovante_url']
            : null;
        $comprovanteLocal = $comprovanteUrl !== null
            && str_starts_with($comprovanteUrl, url('/app/consulta/resultado/'));

        return [
            'chave' => (string) $bloco['chave'],
            'titulo' => (string) ($bloco['titulo'] ?? NomeFonte::de((string) $bloco['chave']) ?? $bloco['chave']),
            // Sem veredito (fontes de dado), azul neutro: entrega não significa regularidade.
            'badge' => [
                'label' => (string) ($badge['label'] ?? 'Resultado disponível'),
                'hex' => $hex,
            ],
            'consultado_em' => $resultado->consultado_em?->format('d/m/Y H:i'),
            'itens' => collect((array) ($bloco['itens'] ?? []))
                ->take(4)
                ->map(fn ($item) => [
                    'label' => (string) ($item['label'] ?? ''),
                    'valor' => (string) ($item['valor'] ?? ''),
                ])->filter(fn (array $item) => $item['label'] !== '' && $item['valor'] !== '')
                ->values(),
            'listas' => collect((array) ($bloco['listas'] ?? []))
                ->take(2)
                ->map(function ($lista) {
                    $linhas = array_values(array_filter((array) ($lista['linhas'] ?? []), 'is_string'));

                    return [
                        'titulo' => (string) ($lista['titulo'] ?? 'Registros'),
                        'linhas' => array_slice($linhas, 0, 3),
                        'total' => count($linhas),
                    ];
                })->filter(fn (array $lista) => $lista['linhas'] !== [])->values(),
            'mensagem' => filled($bloco['mensagem'] ?? null)
                ? (string) Str::limit((string) $bloco['mensagem'], 240)
                : null,
            'comprovante_url' => $comprovanteUrl,
            'comprovante_preview_url' => $comprovanteLocal ? $comprovanteUrl.'?preview=1' : $comprovanteUrl,
            'comprovante_local' => $comprovanteLocal,
            'comprovante_rotulo' => (string) ($bloco['comprovante_rotulo'] ?? 'Ver comprovante'),
            'comprovante_excluido' => $bloco['comprovante_excluido'] ?? null,
            'detalhes_url' => route('app.consulta.lote.show', ['id' => $resultado->consulta_lote_id])
                .'?fonte='.rawurlencode((string) $bloco['chave']),
        ];
    }

    /**
     * O bem deixou de ser uma linha de três palavras.
     *
     * `bens_encontrados.detalhes` guarda o que a fonte trouxe — quadro societário com data de
     * entrada e qualificação, cartório e CNS do imóvel, capital, CNAE, situação cadastral — e o
     * dossiê descartava tudo, exibindo "Empresa · HPTRAVEL LTDA · Participação societária". Quem
     * lia precisava abrir `/app/bens` para saber quem mais estava naquele quadro.
     *
     * @param  Collection<int, BemEncontrado>  $bens
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function bens(Collection $bens, ?int $teto): Collection
    {
        return ($teto === null ? $bens : $bens->take($teto))->map(function (BemEncontrado $bem) {
            $detalhes = (array) ($bem->detalhes ?? []);
            $onde = array_values(array_filter([$bem->municipio, $bem->uf]));

            return [
                'tipo' => Bem::rotuloTipo($bem->tipo),
                'tipo_chave' => $bem->tipo,
                'descricao' => $bem->descricao ?: $bem->identificador ?: 'Bem localizado',
                'identificador' => $bem->identificador,
                'fonte' => $bem->fonte,
                'fonte_rotulo' => NomeFonte::de($bem->fonte),
                'vinculo' => Bem::rotuloVinculo($bem->vinculo),
                'confianca' => Bem::rotuloConfianca($bem->confianca),
                'onde' => $onde === [] ? null : implode('/', $onde),
                'medida' => $this->medida($bem),
                'consultado_em' => $bem->consultado_em?->format('d/m/Y'),
                // Fatos que a fonte publicou e o dossiê jogava fora. Cada linha é rótulo/valor —
                // a tela não precisa conhecer a fonte para desenhar.
                'fatos' => $this->fatosDoBem($bem->tipo, $detalhes),
                'socios' => $this->sociosDoBem($detalhes),
            ];
        })->values();
    }

    private function medida(BemEncontrado $bem): ?string
    {
        $valor = (float) ($bem->medida_valor ?? 0);

        if ($valor <= 0) {
            return null;
        }

        return match ($bem->medida_tipo) {
            Bem::MEDIDA_AREA_HA => number_format($valor, 2, ',', '.').' ha',
            Bem::MEDIDA_AREA_M2 => number_format($valor, 2, ',', '.').' m²',
            Bem::MEDIDA_VALOR_BRL => 'R$ '.number_format($valor, 2, ',', '.'),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $detalhes
     * @return list<array{label: string, valor: string}>
     */
    private function fatosDoBem(string $tipo, array $detalhes): array
    {
        $mapa = $tipo === Bem::TIPO_EMPRESA
            ? [
                'situacao_cadastral' => 'Situação',
                'data_entrada' => 'Entrada na sociedade',
                'qualificacao_descricao' => 'Qualificação',
                'capital_social' => 'Capital social',
                'natureza_juridica' => 'Natureza jurídica',
                'cnae_principal' => 'Atividade principal',
                'porte' => 'Porte',
                'total_socios' => 'Sócios no quadro',
                'endereco' => 'Endereço',
                'competencia' => 'Competência do dump',
            ]
            : [
                'cartorio' => 'Cartório',
                'cns' => 'CNS',
                'matricula' => 'Matrícula',
                'data_pesquisa' => 'Pesquisa em',
                'protocolo' => 'Protocolo',
                'classe' => 'Classe',
                'situacao' => 'Situação',
            ];

        $fatos = [];

        foreach ($mapa as $chave => $label) {
            $valor = $detalhes[$chave] ?? null;

            if ($valor === null || $valor === '' || is_array($valor)) {
                continue;
            }

            if ($chave === 'capital_social') {
                $valor = 'R$ '.number_format((float) $valor, 2, ',', '.');
            }

            if (in_array($chave, ['data_entrada', 'data_pesquisa'], true)) {
                $valor = (string) (DataBr::formatar(substr((string) $valor, 0, 10)) ?? $valor);
            }

            $fatos[] = ['label' => $label, 'valor' => (string) $valor];
        }

        return $fatos;
    }

    /**
     * O quadro societário da empresa, do jeito que a RFB publica: CPF mascarado, nome inteiro.
     *
     * 🔴 A máscara viaja como veio. Ela é o que permite reconhecer a mesma pessoa em dois quadros
     * (a correlação de sócio recorrente), e completá-la aqui seria republicar o que o mascaramento
     * existe para dificultar.
     *
     * @param  array<string, mixed>  $detalhes
     * @return list<array{nome: string, documento: string, qualificacao: string, desde: string|null}>
     */
    private function sociosDoBem(array $detalhes): array
    {
        $socios = [];

        foreach ((array) ($detalhes['socios'] ?? []) as $socio) {
            if (! is_array($socio)) {
                continue;
            }

            $nome = trim((string) ($socio['nome'] ?? ''));

            if ($nome === '') {
                continue;
            }

            $socios[] = [
                'nome' => $nome,
                'documento' => trim((string) ($socio['cpf_cnpj'] ?? '')),
                'qualificacao' => trim((string) ($socio['qualificacao'] ?? '')),
                'desde' => DataBr::formatar(substr((string) ($socio['data_entrada'] ?? ''), 0, 10)),
            ];
        }

        return array_slice($socios, 0, 12);
    }

    /**
     * Certidão sem validade calculada é papel que o leitor tem de conferir na mão.
     *
     * O bloco dizia "emitida em · válida até · arquivo salvo" e deixava a conta com quem lia. Uma
     * certidão vencida e uma emitida ontem tinham a mesma cara, e o PDF arquivado não abria de
     * lugar nenhum — `arquivo_path` já apontava para Meus Arquivos.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function certidoes(int $userId, string $documento, callable $normalizado, ?int $teto): Collection
    {
        return Certidao::where('user_id', $userId)
            ->whereRaw($normalizado('alvo_documento').' = ?', [$documento])
            ->orderByDesc('emitida_em')
            ->orderBy('orgao')
            ->when($teto !== null, fn ($query) => $query->limit($teto))
            ->get()
            ->map(function (Certidao $certidao) {
                $validade = $this->validade($certidao->valida_ate);

                return [
                    'orgao' => $certidao->orgao ?: $certidao->tipo,
                    'tipo' => NomeFonte::de((string) $certidao->tipo) ?? $certidao->tipo,
                    'status' => $certidao->status,
                    'codigo' => $certidao->certidao_codigo,
                    'emitida_em' => $certidao->emitida_em?->format('d/m/Y'),
                    'valida_ate' => $certidao->valida_ate?->format('d/m/Y'),
                    'validade_rotulo' => $validade['rotulo'],
                    'validade_estado' => $validade['estado'],
                    'tem_arquivo' => filled($certidao->arquivo_path),
                    'arquivo_url' => filled($certidao->arquivo_path)
                        ? route('app.arquivos.download', $this->arquivos->identificador((string) $certidao->arquivo_path))
                        : null,
                    'lote_url' => $certidao->consulta_lote_id
                        ? route('app.consulta.lote.show', ['id' => $certidao->consulta_lote_id])
                        : null,
                ];
            })->values();
    }

    /**
     * @return array{rotulo: string, estado: string}
     */
    private function validade(?Carbon $validaAte): array
    {
        if ($validaAte === null) {
            // ⚠️ "Sem validade declarada" ≠ "vencida". Certidão de origem que não publica prazo
            // existe, e carimbar vencimento nela seria inventar um fato contra o próprio acervo.
            return ['rotulo' => 'Sem validade declarada', 'estado' => 'indefinida'];
        }

        $dias = (int) Carbon::today()->diffInDays($validaAte, false);

        if ($dias < 0) {
            return ['rotulo' => 'Vencida há '.abs($dias).' '.(abs($dias) === 1 ? 'dia' : 'dias'), 'estado' => 'vencida'];
        }

        if ($dias === 0) {
            return ['rotulo' => 'Vence hoje', 'estado' => 'vencendo'];
        }

        return [
            'rotulo' => 'Válida por mais '.$dias.' '.($dias === 1 ? 'dia' : 'dias'),
            'estado' => $dias <= 15 ? 'vencendo' : 'valida',
        ];
    }

    /**
     * Certidão pedida e ainda não entregue.
     *
     * O bloco só conhecia certidão EMITIDA, então o alvo com pedido em fila no tribunal aparecia
     * como quem nunca pediu nada — e o usuário pedia de novo. `CertidaoPedido::ABERTOS` é a mesma
     * lista que o acompanhamento usa.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function certidoesPendentes(int $userId, string $documento, callable $normalizado): Collection
    {
        return CertidaoPedido::where('user_id', $userId)
            ->whereRaw($normalizado('alvo_documento').' = ?', [$documento])
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->orderByDesc('solicitado_em')
            ->limit(self::LIMITE_CORRELACAO)
            ->get(['tipo', 'estado', 'entrega', 'solicitado_em'])
            ->map(fn (CertidaoPedido $pedido) => [
                'tipo' => NomeFonte::de((string) $pedido->tipo) ?? $pedido->tipo,
                'estado' => $pedido->estado,
                'entrega' => $pedido->entrega,
                'solicitado_em' => $pedido->solicitado_em?->format('d/m/Y H:i'),
            ])->values();
    }

    /**
     * @param  Collection<int, Processo>  $processos
     * @param  Collection<int, Cliente>  $clientes
     * @param  Collection<int, Participante>  $participantes
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function processos(Collection $processos, Collection $clientes, Collection $participantes, ?int $teto): Collection
    {
        $nomes = $this->nomesDoAlvo($clientes, $participantes);

        return ($teto === null ? $processos : $processos->take($teto))->map(function (Processo $processo) use ($nomes) {
            $polos = $this->polos($processo);

            return [
                'id' => $processo->id,
                'numero' => $processo->numero_formatado ?: $processo->numero_cnj,
                'tribunal' => $processo->tribunal,
                'grau' => $processo->grau,
                'classe' => $processo->classe,
                'assunto' => $processo->assunto,
                'area' => $processo->area,
                'foro' => trim((string) $processo->foro.' '.(string) $processo->vara) ?: null,
                'valor' => $processo->valor_acao > 0
                    ? 'R$ '.number_format((float) $processo->valor_acao, 2, ',', '.')
                    : null,
                'distribuicao_em' => $processo->distribuicao_em?->format('d/m/Y'),
                'ativo' => $processo->ativo,
                'monitorado' => $processo->monitorado,
                // De que lado o alvo está. Sem isso, "12 processos" não distingue quem cobra de
                // quem é cobrado — que é a primeira pergunta de qualquer execução.
                'polo' => $this->poloDoAlvo($polos, $nomes),
                'partes' => $polos,
            ];
        })->values();
    }

    /**
     * As últimas movimentações POR PROCESSO.
     *
     * O teto era global (12 linhas para todos os processos), e um processo movimentado engolia a
     * cota inteira: o dossiê mostrava dez andamentos de uma ação e nenhum das outras onze.
     *
     * @param  Collection<int, Processo>  $processos
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function movimentacoes(Collection $processos): Collection
    {
        if ($processos->isEmpty()) {
            return collect();
        }

        return ProcessoMovimentacao::whereIn('processo_id', $processos->pluck('id'))
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->get(['processo_id', 'data', 'texto', 'tier'])
            ->groupBy('processo_id')
            ->flatMap(fn (Collection $doProcesso) => $doProcesso->take(self::MOVIMENTACOES_POR_PROCESSO))
            ->map(fn (ProcessoMovimentacao $movimentacao) => [
                'processo_id' => $movimentacao->processo_id,
                'data' => $movimentacao->data?->format('d/m/Y'),
                'texto' => $movimentacao->texto,
                'tier' => $movimentacao->tier,
            ])->values();
    }

    /**
     * Alerta aberto, monitoramento ligado e score já calculado — o que está VIGIANDO este alvo.
     *
     * @param  Collection<int, Processo>  $processos
     * @param  list<int>  $participanteIds
     * @return array<string, mixed>
     */
    private function sinais(int $userId, bool $temAlvo, callable $porAlvo, Collection $processos, array $participanteIds): array
    {
        $alertas = $temAlvo
            ? $porAlvo(Alerta::where('user_id', $userId)->where('status', 'ativo'))
                ->orderByDesc('prioridade')
                ->orderByDesc('created_at')
                ->limit(self::LIMITE_CORRELACAO)
                ->get(['titulo', 'severidade', 'categoria', 'vence_em'])
                ->map(fn (Alerta $alerta) => [
                    'titulo' => $alerta->titulo,
                    'severidade' => $alerta->severidade,
                    'categoria' => $alerta->categoria,
                    'vence_em' => $alerta->vence_em?->format('d/m/Y'),
                ])->values()
            : collect();

        $vigilancia = $participanteIds !== []
            ? VigilanciaParte::where('user_id', $userId)
                ->whereIn('participante_id', $participanteIds)
                ->where('status', 'ativa')
                ->count()
            : 0;

        $score = $participanteIds !== []
            ? ParticipanteScore::whereIn('participante_id', $participanteIds)
                ->orderByDesc('ultima_consulta_em')
                ->first(['score_total', 'classificacao', 'ultima_consulta_em'])
            : null;

        return [
            'alertas' => $alertas,
            'processos_monitorados' => $processos->where('monitorado', true)->count(),
            'vigilancia_ativa' => $vigilancia,
            'score' => $score ? [
                'total' => $score->score_total,
                'classificacao' => $score->classificacao,
                'em' => $score->ultima_consulta_em?->format('d/m/Y'),
            ] : null,
        ];
    }

    // ── Correlações ─────────────────────────────────────────────────────────────

    /**
     * O que só aparece cruzando o acervo inteiro.
     *
     * @param  Collection<int, BemEncontrado>  $bens
     * @param  Collection<int, Processo>  $processos
     * @param  Collection<int, Cliente>  $clientes
     * @param  Collection<int, Participante>  $participantes
     * @return list<array<string, mixed>>
     */
    private function correlacoes(
        int $userId,
        string $documento,
        Collection $bens,
        Collection $processos,
        Collection $clientes,
        Collection $participantes,
    ): array {
        $empresas = $bens->where('tipo', Bem::TIPO_EMPRESA);

        return array_values(array_filter([
            $this->socioRecorrente($empresas),
            $this->enderecoSocietario($empresas),
            $this->bemCompartilhado($userId, $documento, $bens),
            $this->processoCompartilhado($userId, $documento, $processos),
            $this->contraparteNoAcervo($userId, $documento, $processos, $clientes, $participantes),
            $this->contatoCompartilhado($userId, $documento, $clientes, $participantes),
            $this->janelaSocietaria($empresas, $processos),
        ]));
    }

    /**
     * A mesma pessoa em dois ou mais quadros societários do alvo.
     *
     * É o vizinho de sociedade — quem acompanha o alvo de empresa em empresa. Casamento por
     * MÁSCARA + nome canônico, o mesmo teto de `GrafoService::promoverMascarados()`: afirma
     * repetição, não identidade.
     *
     * @param  Collection<int, BemEncontrado>  $empresas
     * @return array<string, mixed>|null
     */
    private function socioRecorrente(Collection $empresas): ?array
    {
        $porPessoa = [];

        foreach ($empresas as $empresa) {
            $nomeEmpresa = $empresa->descricao ?: $empresa->identificador;

            foreach ($this->sociosDoBem((array) ($empresa->detalhes ?? [])) as $socio) {
                $chave = NomeCanonico::normalizar($socio['nome']).'|'.$socio['documento'];
                $porPessoa[$chave] ??= ['nome' => $socio['nome'], 'documento' => $socio['documento'], 'empresas' => []];
                $porPessoa[$chave]['empresas'][$nomeEmpresa] = $socio['qualificacao'];
            }
        }

        $itens = [];

        foreach ($porPessoa as $pessoa) {
            if (count($pessoa['empresas']) < 2) {
                continue;
            }

            $itens[] = [
                'texto' => $pessoa['nome'].($pessoa['documento'] !== '' ? ' · '.$pessoa['documento'] : ''),
                'contexto' => 'em '.count($pessoa['empresas']).' empresas do alvo: '
                    .implode(' · ', array_slice(array_keys($pessoa['empresas']), 0, 4)),
            ];
        }

        return $this->correlacao(
            'socio_recorrente',
            'Sócio que se repete',
            $itens,
            'A mesma pessoa aparece no quadro societário de mais de uma empresa ligada a este documento.',
            'O CPF do sócio vem mascarado pela Receita: isto casa máscara e nome, e afirma repetição — não identidade.',
        );
    }

    /**
     * Empresas do alvo no mesmo endereço.
     *
     * @param  Collection<int, BemEncontrado>  $empresas
     * @return array<string, mixed>|null
     */
    private function enderecoSocietario(Collection $empresas): ?array
    {
        $porEndereco = [];

        foreach ($empresas as $empresa) {
            $endereco = trim((string) (((array) ($empresa->detalhes ?? []))['endereco'] ?? ''));

            if ($endereco === '') {
                continue;
            }

            $porEndereco[$endereco][] = $empresa->descricao ?: $empresa->identificador;
        }

        $itens = [];

        foreach ($porEndereco as $endereco => $nomes) {
            if (count($nomes) < 2) {
                continue;
            }

            $itens[] = [
                'texto' => $endereco,
                'contexto' => count($nomes).' empresas: '.implode(' · ', array_slice($nomes, 0, 4)),
            ];
        }

        return $this->correlacao(
            'endereco_societario',
            'Empresas no mesmo endereço',
            $itens,
            'Mais de uma empresa deste documento declara o mesmo endereço na Receita.',
            'Endereço repetido é comum em escritório de contabilidade e em sede compartilhada — é ponto de partida, não conclusão.',
        );
    }

    /**
     * O mesmo bem apontado para outro alvo da conta.
     *
     * @param  Collection<int, BemEncontrado>  $bens
     * @return array<string, mixed>|null
     */
    private function bemCompartilhado(int $userId, string $documento, Collection $bens): ?array
    {
        $identificadores = $bens->pluck('identificador')->filter()->unique()->take(200)->values();

        if ($identificadores->isEmpty()) {
            return null;
        }

        $outros = BemEncontrado::doUsuario($userId)
            ->whereIn('identificador', $identificadores)
            ->where('alvo_documento', '!=', $documento)
            ->orderByDesc('consultado_em')
            ->limit(self::LIMITE_CORRELACAO * 3)
            ->get(['tipo', 'identificador', 'descricao', 'alvo_documento', 'vinculo']);

        $itens = $outros->groupBy('identificador')->take(self::LIMITE_CORRELACAO)
            ->map(function (Collection $linhas, string $identificador) use ($bens) {
                $meu = $bens->firstWhere('identificador', $identificador);
                $documentos = $linhas->pluck('alvo_documento')->unique()
                    ->map(fn (string $doc) => $this->grafo->documentoFormatado($doc))->all();

                return [
                    'texto' => (string) ($meu?->descricao ?: $linhas->first()->descricao ?: $identificador),
                    'contexto' => 'também aparece em '.implode(' · ', array_slice($documentos, 0, 3))
                        .' · '.Bem::rotuloVinculo($linhas->first()->vinculo),
                ];
            })->values()->all();

        return $this->correlacao(
            'bem_compartilhado',
            'Bem que aparece em outro alvo',
            $itens,
            'O mesmo imóvel, marca ou empresa foi localizado também para outro documento do seu acervo.',
            'Cada apontamento mantém o vínculo e a confiança da sua própria fonte; coincidir de identificador não funde os dois registros.',
        );
    }

    /**
     * Dois alvos da conta no mesmo processo.
     *
     * @param  Collection<int, Processo>  $processos
     * @return array<string, mixed>|null
     */
    private function processoCompartilhado(int $userId, string $documento, Collection $processos): ?array
    {
        $cnjs = $processos->pluck('numero_cnj')->filter()->unique()->take(100)->values();

        if ($cnjs->isEmpty()) {
            return null;
        }

        $meus = $processos->pluck('id')->all();

        $outros = Processo::where('user_id', $userId)
            ->whereIn('numero_cnj', $cnjs)
            ->whereNotIn('id', $meus)
            ->with(['cliente:id,documento,razao_social,nome', 'participante:id,documento,razao_social'])
            ->limit(self::LIMITE_CORRELACAO * 2)
            ->get(['id', 'numero_cnj', 'numero_formatado', 'classe', 'cliente_id', 'participante_id']);

        $itens = $outros->map(function (Processo $processo) use ($documento) {
            $outroDocumento = $processo->cliente?->documento ?: $processo->participante?->documento;
            $outroNome = $processo->cliente?->razao_social ?: $processo->cliente?->nome
                ?: $processo->participante?->razao_social;

            if ($outroDocumento !== null && Documento::normalizar($outroDocumento) === $documento) {
                return null;
            }

            return [
                'texto' => (string) ($processo->numero_formatado ?: $processo->numero_cnj),
                'contexto' => trim(($outroNome ?: 'Outro alvo').' · '
                    .($outroDocumento ? $this->grafo->documentoFormatado(Documento::normalizar($outroDocumento)) : '')
                    .' · '.(string) $processo->classe, ' ·'),
            ];
        })->filter()->values()->all();

        return $this->correlacao(
            'processo_compartilhado',
            'Processo em comum com outro alvo',
            $itens,
            'Outro documento do seu acervo responde pelo mesmo número de processo.',
            'O mesmo processo não diz de que lado cada um está — a linha "Partes" de cada processo é quem responde isso.',
        );
    }

    /**
     * O nome de outro cadastro da conta aparecendo no polo do processo do alvo.
     *
     * É a correlação que nenhuma fonte entrega: o polo vem como texto livre do tribunal, e só
     * comparando com o cadastro é que "Brasil do Pinhal Pereira Salomao" deixa de ser um nome na
     * tela e vira o cliente que está do outro lado.
     *
     * @param  Collection<int, Processo>  $processos
     * @param  Collection<int, Cliente>  $clientes
     * @param  Collection<int, Participante>  $participantes
     * @return array<string, mixed>|null
     */
    private function contraparteNoAcervo(
        int $userId,
        string $documento,
        Collection $processos,
        Collection $clientes,
        Collection $participantes,
    ): ?array {
        if ($processos->isEmpty()) {
            return null;
        }

        $nomesDoAlvo = $this->nomesDoAlvo($clientes, $participantes);

        $cadastro = Cliente::where('user_id', $userId)
            ->whereRaw(Documento::sqlChave('documento').' <> ?', [$documento])
            ->get(['documento', 'nome', 'razao_social'])
            ->map(fn (Cliente $c) => ['documento' => $c->documento, 'nome' => $c->razao_social ?: $c->nome])
            ->concat(
                Participante::where('user_id', $userId)
                    ->whereRaw(Documento::sqlChave('documento').' <> ?', [$documento])
                    ->get(['documento', 'razao_social'])
                    ->map(fn (Participante $p) => ['documento' => $p->documento, 'nome' => $p->razao_social])
            )
            ->filter(fn (array $linha) => trim((string) $linha['nome']) !== '')
            ->take(400)
            ->values();

        if ($cadastro->isEmpty()) {
            return null;
        }

        $itens = [];

        foreach ($processos->take(self::LIMITE_PROCESSOS) as $processo) {
            foreach ($this->polos($processo) as $polo) {
                $canonico = NomeCanonico::normalizar((string) $polo['nomes']);

                foreach ($cadastro as $linha) {
                    $nome = NomeCanonico::normalizar((string) $linha['nome']);

                    if (strlen($nome) < 8 || ! str_contains($canonico, $nome)) {
                        continue;
                    }

                    if (in_array($nome, $nomesDoAlvo, true)) {
                        continue;
                    }

                    $itens[] = [
                        'texto' => $linha['nome'].' · '.$polo['papel'],
                        'contexto' => ($processo->numero_formatado ?: $processo->numero_cnj)
                            .' · '.$this->grafo->documentoFormatado(Documento::normalizar((string) $linha['documento'])),
                    ];
                }
            }
        }

        return $this->correlacao(
            'contraparte_no_acervo',
            'Cadastro seu do outro lado do processo',
            array_slice($itens, 0, self::LIMITE_CORRELACAO),
            'Um nome do seu cadastro aparece como parte em processo deste alvo.',
            'O casamento é por NOME publicado pelo tribunal, sem documento na origem: homônimo existe, e confirmar é leitura da peça.',
        );
    }

    /**
     * Telefone ou e-mail que outro cadastro da conta também publica.
     *
     * @param  Collection<int, Cliente>  $clientes
     * @param  Collection<int, Participante>  $participantes
     * @return array<string, mixed>|null
     */
    private function contatoCompartilhado(
        int $userId,
        string $documento,
        Collection $clientes,
        Collection $participantes,
    ): ?array {
        $telefones = $clientes->pluck('telefone')->concat($participantes->pluck('telefone'))
            ->map(fn ($t) => preg_replace('/\D/', '', (string) $t))
            ->filter(fn (string $t) => strlen($t) >= 10)->unique()->values();

        $emails = $clientes->pluck('email')
            ->map(fn ($e) => mb_strtolower(trim((string) $e)))
            ->filter(fn (string $e) => $e !== '')->unique()->values();

        if ($telefones->isEmpty() && $emails->isEmpty()) {
            return null;
        }

        $itens = [];

        $outros = Cliente::where('user_id', $userId)
            ->whereRaw(Documento::sqlChave('documento').' <> ?', [$documento])
            ->where(function ($q) use ($telefones, $emails) {
                if ($telefones->isNotEmpty()) {
                    $q->whereIn(\Illuminate\Support\Facades\DB::raw("regexp_replace(coalesce(telefone, ''), '[^0-9]', '', 'g')"), $telefones->all());
                }

                if ($emails->isNotEmpty()) {
                    $telefones->isNotEmpty()
                        ? $q->orWhereIn(\Illuminate\Support\Facades\DB::raw('lower(email)'), $emails->all())
                        : $q->whereIn(\Illuminate\Support\Facades\DB::raw('lower(email)'), $emails->all());
                }
            })
            ->limit(self::LIMITE_CORRELACAO)
            ->get(['documento', 'nome', 'razao_social', 'telefone', 'email']);

        foreach ($outros as $outro) {
            $ponto = $telefones->contains(preg_replace('/\D/', '', (string) $outro->telefone))
                ? 'telefone '.$outro->telefone
                : 'e-mail '.$outro->email;

            $itens[] = [
                'texto' => (string) ($outro->razao_social ?: $outro->nome ?: $outro->documento),
                'contexto' => 'mesmo '.$ponto,
            ];
        }

        return $this->correlacao(
            'contato_compartilhado',
            'Contato em comum no seu cadastro',
            $itens,
            'Outro cadastro da conta publica o mesmo telefone ou e-mail deste alvo.',
            'Contato repetido liga administração, não patrimônio: contador, escritório e grupo familiar produzem o mesmo sinal.',
        );
    }

    /**
     * Movimento societário perto da distribuição de um processo.
     *
     * 🔴 A tela NÃO chama isso de fraude à execução, e o texto diz por quê. O que existe é
     * coincidência de datas entre dois fatos públicos; o resto é leitura de quem conduz o caso.
     *
     * @param  Collection<int, BemEncontrado>  $empresas
     * @param  Collection<int, Processo>  $processos
     * @return array<string, mixed>|null
     */
    private function janelaSocietaria(Collection $empresas, Collection $processos): ?array
    {
        $distribuicoes = $processos->filter(fn (Processo $p) => $p->distribuicao_em !== null);

        if ($distribuicoes->isEmpty() || $empresas->isEmpty()) {
            return null;
        }

        $itens = [];

        foreach ($empresas as $empresa) {
            $entrada = substr((string) (((array) ($empresa->detalhes ?? []))['data_entrada'] ?? ''), 0, 10);

            if ($entrada === '') {
                continue;
            }

            try {
                $data = Carbon::parse($entrada);
            } catch (\Throwable) {
                continue;
            }

            foreach ($distribuicoes as $processo) {
                $dias = (int) $processo->distribuicao_em->diffInDays($data, false);

                if (abs($dias) > self::JANELA_DIAS) {
                    continue;
                }

                $quando = $dias >= 0
                    ? abs($dias).' dias DEPOIS'
                    : abs($dias).' dias ANTES';

                $itens[] = [
                    'texto' => ($empresa->descricao ?: $empresa->identificador).' · entrada em '.$data->format('d/m/Y'),
                    'contexto' => $quando.' da distribuição de '
                        .($processo->numero_formatado ?: $processo->numero_cnj)
                        .' ('.$processo->distribuicao_em->format('d/m/Y').')',
                ];
            }
        }

        return $this->correlacao(
            'janela_societaria',
            'Movimento societário perto de um processo',
            array_slice($itens, 0, self::LIMITE_CORRELACAO),
            'Entrada em sociedade a menos de '.self::JANELA_DIAS.' dias da distribuição de um processo do alvo.',
            'É coincidência de DATAS entre dois fatos públicos. Não afirma intenção, blindagem nem fraude — quem conclui isso é a peça, com a prova.',
        );
    }

    /**
     * @param  list<array{texto: string, contexto: string}>  $itens
     * @return array<string, mixed>|null
     */
    private function correlacao(string $chave, string $titulo, array $itens, string $explica, string $naoAfirma): ?array
    {
        if ($itens === []) {
            return null;
        }

        return [
            'chave' => $chave,
            'titulo' => $titulo,
            'total' => count($itens),
            'itens' => array_slice($itens, 0, self::LIMITE_CORRELACAO),
            'explica' => $explica,
            'nao_afirma' => $naoAfirma,
        ];
    }

    // ── Apoio ───────────────────────────────────────────────────────────────────

    /**
     * @return list<array{papel: string, nomes: string}>
     */
    private function polos(Processo $processo): array
    {
        $polos = [];

        foreach ((array) ($processo->polos ?? []) as $papel => $nomes) {
            if (! is_string($nomes) || trim($nomes) === '') {
                continue;
            }

            $chave = mb_strtolower(trim((string) $papel));

            $polos[] = [
                'papel' => self::POLOS[$chave] ?? Str::ucfirst($chave),
                // O tribunal cola "Advogado: Fulano" no mesmo campo da parte. A parte é o que
                // interessa na ficha; o advogado fica para a tela do processo.
                'nomes' => trim((string) preg_split('/\s+Advogad[oa]:/u', $nomes)[0]),
            ];
        }

        return $polos;
    }

    /**
     * @param  list<array{papel: string, nomes: string}>  $polos
     * @param  list<string>  $nomesDoAlvo
     */
    private function poloDoAlvo(array $polos, array $nomesDoAlvo): ?string
    {
        foreach ($polos as $polo) {
            $canonico = NomeCanonico::normalizar($polo['nomes']);

            foreach ($nomesDoAlvo as $nome) {
                if (strlen($nome) >= 8 && str_contains($canonico, $nome)) {
                    return $polo['papel'];
                }
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Cliente>  $clientes
     * @param  Collection<int, Participante>  $participantes
     * @return list<string>
     */
    private function nomesDoAlvo(Collection $clientes, Collection $participantes): array
    {
        return $clientes->map(fn (Cliente $c) => $c->razao_social ?: $c->nome)
            ->concat($participantes->pluck('razao_social'))
            ->filter(fn ($nome) => trim((string) $nome) !== '')
            ->map(fn (string $nome) => NomeCanonico::normalizar($nome))
            ->unique()
            ->values()
            ->all();
    }
}
