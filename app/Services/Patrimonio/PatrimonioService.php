<?php

namespace App\Services\Patrimonio;

use App\Models\BemEncontrado;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Fontes\Advocacia\ImoveisIptuFonte;
use App\Support\Bem;
use App\Support\Documento;
use App\Support\Telegram\ComandoSkynet;
use Illuminate\Support\Facades\DB;

/**
 * Agregador patrimonial: transforma o `resultado_dados` (jsonb POR FONTE) em linhas POR BEM.
 *
 * Produto: docs/produtos/busca-de-bens/README.md. A camada de consultas responde "o que a fonte X disse
 * sobre este documento"; o cliente pergunta "que bens este documento tem". Este serviço faz a
 * virada de eixo, e é o único lugar do sistema que decide `tipo`/`vinculo`/`confianca` de um bem.
 *
 * 🔴 Três regras que não podem ser afrouxadas sem quebrar a promessa do produto:
 *
 * 1. **Nenhum extrator promove vínculo.** A SPU cadastra ocupante de área da União — o dono é a
 *    União, e o extrator crava `ocupante`, não `proprietario`. O SIGEF certifica DETENTOR. Quem
 *    confirma titularidade é a matrícula (ou a Pesquisa Qualificada do ONR, fase F3).
 * 2. **Bem inexistente na resposta é bem que não veio, não bem que não existe.** Nenhum extrator
 *    escreve linha "sem bens"; ausência é ausência NA BASE, e quem diz isso é a declaração de
 *    cobertura da tela ([[project-falso-nada-consta-lista]]).
 * 3. **Fonte que falhou não gera bem.** `status_consulta` diferente de SUCESSO / `status`
 *    INDETERMINADO devolvem zero linhas — inferir patrimônio de resposta ilegível é o defeito da
 *    certidão consolidada ([[project-certidao-consolidada-bases]]).
 */
class PatrimonioService
{
    /** Fontes que este serviço sabe ler. Fonte fora daqui é ignorada, nunca adivinhada. */
    public const FONTES_SUPORTADAS = [
        'pesquisa_previa_bens',
        'spu_dados_imoveis',
        'imoveis_iptu',
        'spu_certidao_imoveis',
        'sigef_parcelas',
        'sigef_detalhes_parcela',
        'vinculos_societarios',
        'participacao_societaria',
        'inpi_marcas_titular',
        'bcb_valores_receber',
        'historico_veicular',
        'confirmacao_veicular',
    ];

    /**
     * Fontes que DESCOBREM bem a partir do CPF/CNPJ (sem precisar do identificador do bem).
     * É a composição do kit `busca-de-bens` — mantida aqui porque o kit é dado editável no admin
     * e o serviço não pode depender de alguém não ter mexido nele.
     */
    public const FONTES_DESCOBERTA = [
        'spu_dados_imoveis',
        'sigef_parcelas',
        'inpi_marcas_titular',
        'bcb_valores_receber',
        'participacao_societaria',
    ];

    /**
     * Motivo de "fonte fora da busca": ela nunca foi contratada neste lote.
     *
     * 🔴 É const porque a TELA precisa separar isto de "a fonte não respondeu". As duas viram
     * ausência de bem na cabeça de quem lê, mas só a segunda é defeito: alarme amarelo dizendo
     * "não trouxe tudo" num dossiê onde o usuário comprou só a busca societária é ruído, e ruído
     * repetido é o que faz o aviso que importa (relação truncada) deixar de ser lido. Casar por
     * literal na blade seria a mesma regra escrita duas vezes.
     */
    public const MOTIVO_FORA_DA_BUSCA = 'A fonte não foi incluída nesta busca.';

    /**
     * Todas as portas que descobrem patrimônio. Duas ficam FORA do kit `busca-de-bens`
     * (`FONTES_DESCOBERTA`) e por motivos diferentes, mas com a mesma consequência: entrar no kit
     * destruiria o preço previsível de R$ 3,60 que é a promessa dele.
     *
     * - `pesquisa_previa_bens` cobra EMOLUMENTO por UF (SP R$ 7,62 × RJ R$ 122,39 — 16x), então não
     *   tem preço único para anunciar.
     * - `historico_veicular` é Direct Data: custo de tabela R$ 1,80 contra os R$ 1,00 das demais, e
     *   preço de venda de R$ 3,00 a R$ 4,90. Sozinha, ela mais que dobraria o kit.
     *
     * As duas continuam aparecendo na recomendação por alvo e no drawer do canvas — à la carte, com
     * o preço à vista, que é como toda fonte cara entra no produto.
     */
    public const FONTES_BUSCA_PATRIMONIAL = [
        'pesquisa_previa_bens',
        'historico_veicular',
        ...self::FONTES_DESCOBERTA,
    ];

    /**
     * Linhas por bem a partir do `resultado_dados` inteiro de um alvo.
     *
     * Puro: não toca banco. Recebe o jsonb, devolve arrays prontos para persistir ou renderizar.
     *
     * 🔴 **`$documentoAlvo` não é enfeite: sem ele a `confirmacao_veicular` não tem veredito.**
     * Aquela fonte devolve o CPF/CNPJ de quem consta como dono HOJE, e o único jeito de saber se
     * isso é patrimônio do alvo ou de terceiro é comparar os dois documentos. Sem o alvo em mãos, a
     * confirmação vira ficha técnica de carro — que é o que ela NÃO é. Fica opcional para não
     * quebrar quem chama `extrair()` só para renderizar; quem persiste (`persistir()`) sempre passa.
     *
     * @param  array<string, mixed>  $resultadoDados
     * @return array<int, array<string, mixed>>
     */
    public function extrair(array $resultadoDados, ?string $documentoAlvo = null): array
    {
        $bens = [];

        foreach (self::FONTES_SUPORTADAS as $fonte) {
            $bloco = $resultadoDados[$fonte] ?? null;
            if (! is_array($bloco) || ! $this->blocoUtilizavel($bloco)) {
                continue;
            }

            $extraidos = match ($fonte) {
                'pesquisa_previa_bens' => $this->dePesquisaPrevia($bloco),
                'spu_dados_imoveis' => $this->deSpuDados($bloco),
                'spu_certidao_imoveis' => $this->deSpuCertidao($bloco),
                'imoveis_iptu' => $this->deImoveisIptu($bloco),
                'sigef_parcelas' => $this->deSigef($bloco),
                'sigef_detalhes_parcela' => $this->deSigefDetalhe($bloco),
                'vinculos_societarios' => $this->deVinculosSocietarios($bloco),
                'participacao_societaria' => $this->deParticipacaoSocietaria($bloco),
                'inpi_marcas_titular' => $this->deInpi($bloco),
                'bcb_valores_receber' => $this->deBcb($bloco),
                'historico_veicular' => $this->deHistoricoVeicular($bloco),
                'confirmacao_veicular' => $this->deConfirmacaoVeicular($bloco, $documentoAlvo),
                default => [],
            };

            foreach ($extraidos as $bem) {
                $bem['fonte'] = $fonte;
                $bem['consultado_em'] ??= $bloco['consultado_em'] ?? null;
                $bens[] = $this->normalizarLinha($bem);
            }
        }

        return $this->deduplicar($bens);
    }

    /**
     * Persiste os bens de um resultado de consulta. Idempotente: reprocessar o mesmo lote
     * atualiza as linhas, nunca duplica (unique `bens_encontrados_alvo_bem_uq`).
     *
     * @return int quantidade de bens gravados/atualizados
     */
    public function persistir(ConsultaResultado $resultado): int
    {
        $alvo = $resultado->participante ?: $resultado->cliente;
        if (! $alvo) {
            return 0;
        }

        return $this->gravar(
            $alvo,
            $resultado->participante_id ? BemEncontrado::ALVO_PARTICIPANTE : BemEncontrado::ALVO_CLIENTE,
            $resultado->cliente_id,
            $resultado->participante_id,
            (array) $resultado->resultado_dados,
            $resultado->consulta_lote_id,
            $resultado->consultado_em,
        );
    }

    /**
     * Persiste bens de um `resultado_dados` pago FORA de lote, direto no cadastro do alvo.
     *
     * Existe para a resolução de semente da investigação (`ResolverAlvoPorSemente`): ela cobra e
     * pergunta ao bot antes de o alvo existir, então não há `consulta_resultados` para projetar.
     * O formato é o mesmo `{fonte: bloco}` do lote, e o extrator e as travas (promover sim,
     * rebaixar nunca; nulo não apaga dado pago) são os mesmos do `persistir()`.
     *
     * @param  array<string, mixed>  $resultadoDados
     * @return int quantidade de bens gravados/atualizados
     */
    public function persistirNoCadastro(
        \App\Models\Cliente|\App\Models\Participante $alvo,
        array $resultadoDados,
        mixed $consultadoEm = null,
    ): int {
        $ehParticipante = $alvo instanceof \App\Models\Participante;

        return $this->gravar(
            $alvo,
            $ehParticipante ? BemEncontrado::ALVO_PARTICIPANTE : BemEncontrado::ALVO_CLIENTE,
            $ehParticipante ? null : $alvo->id,
            $ehParticipante ? $alvo->id : null,
            $resultadoDados,
            null,
            $consultadoEm,
        );
    }

    /** @param  array<string, mixed>  $resultadoDados */
    private function gravar(
        \App\Models\Cliente|\App\Models\Participante $alvo,
        string $alvoTipo,
        ?int $clienteId,
        ?int $participanteId,
        array $resultadoDados,
        ?int $consultaLoteId,
        mixed $consultadoEm,
    ): int {
        $documento = Documento::normalizar((string) ($alvo->documento ?? '')) ?? '';
        $userId = (int) ($alvo->user_id ?? 0);
        if ($documento === '' || $userId === 0) {
            return 0;
        }

        $bens = $this->extrair($resultadoDados, $documento);
        if ($bens === []) {
            return 0;
        }

        $gravados = 0;

        foreach ($bens as $bem) {
            $chave = self::chaveBem($userId, $alvoTipo, $documento, $bem['tipo'], $bem['identificador']);
            DB::transaction(function () use ($chave, $bem, $participanteId, $clienteId, $consultaLoteId, $consultadoEm) {
                self::travarBem($chave);
                $existente = BemEncontrado::where($chave)->lockForUpdate()->first();

                // Promover é permitido, rebaixar não: a matrícula que confirmou um imóvel não volta a
                // ser "cadastro oficial" porque a ficha da SPU rodou depois. Sem esta trava, a ordem
                // das consultas mudaria o veredito na tela.
                $rebaixaria = $existente
                    && Bem::forca($bem['confianca']) < Bem::forca($existente->confianca);

                $valores = [
                    'participante_id' => $participanteId,
                    'cliente_id' => $clienteId,
                    'descricao' => $bem['descricao'],
                    'uf' => $bem['uf'],
                    'municipio' => $bem['municipio'],
                    'medida_tipo' => $bem['medida_tipo'],
                    'medida_valor' => $bem['medida_valor'],
                    'consulta_lote_id' => $consultaLoteId,
                    'consultado_em' => $bem['consultado_em'] ?: $consultadoEm,
                    'detalhes' => $bem['detalhes'],
                ];

                if (! $rebaixaria) {
                    $valores['vinculo'] = $bem['vinculo'];
                    $valores['confianca'] = $bem['confianca'];
                    $valores['fonte'] = $bem['fonte'];
                }

                // Campo nulo vindo de uma fonte mais pobre não apaga o que outra já trouxe: a certidão
                // da SPU informa UF/município, a ficha não. Sobrescrever com null perderia dado pago.
                if ($existente) {
                    foreach (['descricao', 'uf', 'municipio', 'medida_tipo', 'medida_valor'] as $campo) {
                        if (($valores[$campo] ?? null) === null) {
                            unset($valores[$campo]);
                        }
                    }

                    // 🔴 `detalhes` também é dado pago, e era escrito por cima sem guarda. Rodar o kit
                    // de novo depois de comprar o detalhe da parcela apagava cartório/matrícula/
                    // situação — e, como o `ja_entregue_se` olha justamente o `cartorio`, o dossiê
                    // voltava a OFERECER o aprofundamento já pago. Funde: o que chega preenche, o que
                    // já existe só é substituído por valor não-nulo.
                    $valores['detalhes'] = array_merge(
                        (array) ($existente->detalhes ?? []),
                        array_filter((array) ($valores['detalhes'] ?? []), fn ($v) => $v !== null),
                    );
                }

                BemEncontrado::updateOrCreate($chave, $valores);
            });
            $gravados++;
        }

        $this->marcarZonaRural($userId, $alvoTipo, $documento);

        return $gravados;
    }

    public static function chaveBem(int $usuario, string $alvo, string $documento, string $tipo, string $identificador): array
    {
        return [
            'user_id' => $usuario, 'alvo_tipo' => $alvo, 'alvo_documento' => $documento,
            'tipo' => $tipo, 'identificador' => $identificador,
        ];
    }

    public static function travarBem(array $chave): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', [implode(':', $chave)]);
    }

    public static function identificadorMatricula(?string $cns, ?string $matricula): string
    {
        return implode('/', array_filter([$cns, $matricula], fn ($valor) => filled($valor)));
    }

    /**
     * Carimba `detalhes.zona = rural` no imóvel do ONR que o INCRA já apontou pela MESMA matrícula.
     *
     * É a única prova de zona que o produto tem hoje, e ela existe de graça: o
     * `sigef_detalhes_parcela` devolve `cns` + `matricula` da parcela certificada, que é exatamente
     * a identidade registral com que a Pesquisa Prévia grava o bem (`{cns}/{matricula}`). Casando as
     * duas, a fazenda que a prévia trouxe sem zona passa a dizer que é rural — com a origem escrita
     * ao lado, porque quem afirma é o INCRA, não o registro.
     *
     * 🔴 **Marca `detalhes`, nunca o `tipo`.** O tipo entra na chave de dedup
     * (`alvo, tipo, identificador`): promover o tipo aqui faria o `extrair()` da próxima
     * reprocessagem recriar a linha `imovel_matriculado` do zero, e o dossiê passaria a listar o
     * mesmo imóvel duas vezes — uma como matriculado, outra como rural.
     *
     * ⚠️ Roda nos DOIS sentidos de propósito: varre o alvo inteiro, não só o resultado recém-gravado.
     * A ordem das compras é do usuário — ele pode comprar o detalhe do SIGEF antes ou depois da
     * prévia —, e um passe que só olhasse o lote atual acertaria numa ordem e calaria na outra.
     */
    private function marcarZonaRural(int $userId, string $alvoTipo, string $documento): void
    {
        $rurais = BemEncontrado::doUsuario($userId)
            ->doAlvo($alvoTipo, $documento)
            ->where('tipo', Bem::TIPO_IMOVEL_RURAL)
            ->get();

        $identidades = [];

        foreach ($rurais as $rural) {
            $detalhes = (array) ($rural->detalhes ?? []);
            $cns = $this->texto($detalhes['cns'] ?? null);
            $matricula = $this->texto($detalhes['matricula'] ?? null);

            if ($cns === null || $matricula === null) {
                continue;
            }

            $identidades[$cns.'/'.$matricula] = $rural->fonte;
        }

        if ($identidades === []) {
            return;
        }

        $matriculados = BemEncontrado::doUsuario($userId)
            ->doAlvo($alvoTipo, $documento)
            ->where('tipo', Bem::TIPO_IMOVEL_MATRICULADO)
            ->whereIn('identificador', array_keys($identidades))
            ->get();

        foreach ($matriculados as $bem) {
            DB::transaction(function () use ($bem, $identidades) {
                $atual = BemEncontrado::lockForUpdate()->find($bem->id);
                $detalhes = (array) $atual?->detalhes;
                if ($atual === null || ($detalhes['zona'] ?? null) === Bem::ZONA_RURAL) {
                    return;
                }

                $detalhes['zona'] = Bem::ZONA_RURAL;
                $detalhes['zona_origem'] = $identidades[$atual->identificador];
                $atual->update(['detalhes' => $detalhes]);
            });
        }
    }

    /**
     * Bens conhecidos de um alvo, mais forte primeiro.
     *
     * @return \Illuminate\Support\Collection<int, BemEncontrado>
     */
    public function doAlvo(int $userId, string $alvoTipo, string $documento)
    {
        return BemEncontrado::doUsuario($userId)
            ->doAlvo($alvoTipo, $documento)
            ->get()
            ->sortByDesc(fn (BemEncontrado $b) => Bem::forca($b->confianca))
            ->values();
    }

    /**
     * Resumo por alvo para a tela índice: quantos bens, de que tipos, quando foi a última busca.
     *
     * @return array<int, array<string, mixed>>
     */
    public function alvosComBens(int $userId): array
    {
        $linhas = BemEncontrado::doUsuario($userId)
            ->with(['participante:id,razao_social,documento', 'cliente:id,nome,razao_social,documento'])
            ->orderByDesc('consultado_em')
            ->get();

        $porAlvo = [];

        foreach ($linhas as $bem) {
            $chave = $bem->alvo_tipo.':'.$bem->alvo_documento;

            if (! isset($porAlvo[$chave])) {
                $alvo = $bem->participante ?: $bem->cliente;
                $porAlvo[$chave] = [
                    'alvo_tipo' => $bem->alvo_tipo,
                    'alvo_id' => $bem->participante_id ?: $bem->cliente_id,
                    'documento' => $bem->alvo_documento,
                    'nome' => $alvo?->razao_social ?: ($alvo?->nome ?? null) ?: $bem->alvo_documento,
                    'total' => 0,
                    'tipos' => [],
                    'bens' => [],
                    'ultima_busca' => $bem->consultado_em,
                ];
            }

            $porAlvo[$chave]['total']++;
            $porAlvo[$chave]['tipos'][$bem->tipo] = ($porAlvo[$chave]['tipos'][$bem->tipo] ?? 0) + 1;
            $porAlvo[$chave]['bens'][] = $bem;

            if ($bem->consultado_em && (
                ! $porAlvo[$chave]['ultima_busca']
                || $bem->consultado_em->gt($porAlvo[$chave]['ultima_busca'])
            )) {
                $porAlvo[$chave]['ultima_busca'] = $bem->consultado_em;
            }
        }

        return array_values($porAlvo);
    }

    /**
     * Documentos registrais e relatórios já comprados, ligados ao alvo e à matrícula correta.
     *
     * A Pesquisa Prévia descobre a matrícula; visualização e inteiro teor são resultados separados
     * no motor. Sem esta junção, o PDF existe em `consulta_resultados` e some justamente do acervo
     * onde o usuário procura o imóvel. A associação usa alvo + matrícula e nunca tenta inferir
     * titularidade do conteúdo, que continua sendo documento para leitura humana.
     *
     * @return array<string, array{relatorios: list<array<string, mixed>>, matriculas: array<string, list<array<string, mixed>>>}>
     */
    public function documentosRegistrais(int $userId): array
    {
        $fontes = ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'];

        $resultados = ConsultaResultado::query()
            ->with([
                'lote:id,user_id',
                'participante:id,user_id,documento',
                'cliente:id,user_id,documento',
            ])
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where(function ($q) use ($fontes) {
                foreach ($fontes as $fonte) {
                    $q->orWhereRaw("jsonb_exists(resultado_dados, '{$fonte}')");
                }
            })
            ->orderByDesc('consultado_em')
            ->orderByDesc('id')
            ->get();

        $saida = [];
        $vistos = [];

        foreach ($resultados as $resultado) {
            $alvo = $resultado->participante ?: $resultado->cliente;
            $documento = Documento::normalizar((string) ($alvo?->documento ?? '')) ?? '';
            if ($documento === '') {
                continue;
            }

            $tipo = $resultado->participante_id
                ? BemEncontrado::ALVO_PARTICIPANTE
                : BemEncontrado::ALVO_CLIENTE;
            $alvoChave = $tipo.':'.$documento;
            $saida[$alvoChave] ??= ['relatorios' => [], 'matriculas' => []];
            $dados = (array) $resultado->resultado_dados;

            foreach ($fontes as $fonte) {
                $bloco = (array) ($dados[$fonte] ?? []);
                if ($bloco === []) {
                    continue;
                }

                $status = strtoupper((string) ($bloco['status_consulta'] ?? ''));
                $temArquivo = ! empty($bloco['comprovante_arquivo']) || filter_var($bloco['comprovante'] ?? null, FILTER_VALIDATE_URL);
                if ($status !== 'EM_EMISSAO' && ! $temArquivo) {
                    continue;
                }

                $matricula = $this->texto(
                    data_get($bloco, 'identificadores.matricula')
                    ?? data_get($dados, '_alvo_contexto.imovel_matricula')
                    ?? ($bloco['matricula'] ?? null),
                );
                $matriculaChave = $this->chaveMatricula($matricula);
                $dedup = $alvoChave.':'.$fonte.':'.($matriculaChave ?: 'relatorio');
                if (isset($vistos[$dedup])) {
                    continue;
                }
                $vistos[$dedup] = true;

                $url = route('app.consulta.comprovante', [
                    'resultado' => $resultado->id,
                    'fonte' => $fonte,
                ]);
                $item = [
                    'fonte' => $fonte,
                    'titulo' => match ($fonte) {
                        'pesquisa_previa_bens' => 'Relatório da Pesquisa Nacional de Bens',
                        'registradores_matricula' => 'Visualização da matrícula',
                        'registradores_certidao' => 'Certidão de inteiro teor',
                    },
                    'matricula' => $matricula,
                    'disponivel' => $temArquivo,
                    'em_emissao' => $status === 'EM_EMISSAO',
                    'fe_publica' => $fonte === 'registradores_certidao',
                    'preview_url' => $temArquivo ? $url.'?preview=1' : null,
                    'download_url' => $temArquivo ? $url : null,
                    'consultado_em' => $resultado->consultado_em,
                    'numero_pedido' => data_get($bloco, 'identificadores.numero_pedido'),
                ];

                if ($fonte === 'pesquisa_previa_bens') {
                    $saida[$alvoChave]['relatorios'][] = $item;
                } elseif ($matriculaChave !== '') {
                    $saida[$alvoChave]['matriculas'][$matriculaChave][] = $item;
                }
            }
        }

        return $saida;
    }

    /**
     * Cobertura REAL da última busca deste alvo — a que olha o resultado, não o texto de vitrine.
     *
     * 🔴 Existe porque `cobertura()` ficou escrita, testada e **nunca chamada** até 2026-08-15: o
     * dossiê exibia só a cobertura ESTÁTICA do controller (o que o produto rastreia em tese) e
     * engolia dois avisos que só o resultado conhece — fonte que não respondeu e relação truncada
     * na página 1. Medido na Petrobras: 20 marcas exibidas de **1.022** existentes, sem um sinal
     * na tela. Ver `docs/produtos/busca-de-bens/estado-atual.md` §8.2.
     *
     * Devolve `null` quando não há resultado nenhum para o alvo — aí não há o que declarar, e
     * inventar "tudo consultado" seria pior que o silêncio.
     *
     * @return array<string, mixed>|null
     */
    public function coberturaDoAlvo(int $userId, string $alvoTipo, string $documento): ?array
    {
        $documento = Documento::normalizar($documento) ?? '';
        if ($documento === '') {
            return null;
        }

        // O dossiê agrega bens de vários lotes; a declaração acompanha a busca MAIS RECENTE que
        // trouxe uma fonte de descoberta patrimonial. A Pesquisa Prévia é uma busca própria, fora
        // do kit por ter emolumento por UF; ignorá-la aqui fazia o dossiê urbano perder a cobertura
        // real justamente depois de a fonte localizar a matrícula.
        $resultado = $this->buscasPatrimoniais($userId, $alvoTipo, $documento)->first();

        if (! $resultado) {
            return null;
        }

        return $this->cobertura((array) $resultado->resultado_dados) + [
            'consultado_em' => $resultado->consultado_em,
        ];
    }

    /**
     * Quando cada porta de descoberta patrimonial já rodou para este alvo — a memória que separa
     * "ainda não procuramos aqui" de "procuramos e a base não tem".
     *
     * 🔴 Varre TODOS os resultados do alvo, não só o último. `coberturaDoAlvo()` olha a busca mais
     * recente porque declara UMA busca; a recomendação declara o ALVO, e as duas leituras divergem
     * assim que existe um segundo lote: quem comprou o kit em agosto e a societária em setembro
     * teria as quatro fontes do kit anunciadas como "nunca consultadas" — vendendo de novo o que já
     * foi pago, que é o defeito caro num produto de execução.
     *
     * "Rodou" é `blocoUtilizavel()`: `NAO_ENCONTRADO` conta (a origem respondeu "não há cadastro", e
     * isso foi pago), fonte que falhou não conta — essa precisa mesmo voltar à recomendação.
     *
     * A Pesquisa Prévia devolve também as UFs, porque ela cobra POR ESTADO: dizer "já feita" sem
     * dizer onde transformaria uma busca no Mato Grosso do Sul em resposta sobre São Paulo.
     *
     * @return array<string, array{consultado_em: \Illuminate\Support\Carbon|null, ufs: array<string, array{consultado_em: \Illuminate\Support\Carbon|null, registros: int}>}>
     */
    public function buscasPorFonte(int $userId, string $alvoTipo, string $documento): array
    {
        $documento = Documento::normalizar($documento) ?? '';
        if ($documento === '') {
            return [];
        }

        $buscas = [];

        foreach ($this->buscasPatrimoniais($userId, $alvoTipo, $documento)->get() as $resultado) {
            $dados = (array) $resultado->resultado_dados;

            foreach (self::FONTES_BUSCA_PATRIMONIAL as $fonte) {
                $bloco = $dados[$fonte] ?? null;

                if (! is_array($bloco) || ! $this->blocoUtilizavel($bloco)) {
                    continue;
                }

                // Ordenado do mais recente para o mais antigo: a primeira vez que a fonte aparece
                // já é a data que a tela mostra.
                $buscas[$fonte] ??= ['consultado_em' => $resultado->consultado_em, 'ufs' => []];

                if ($fonte !== 'pesquisa_previa_bens') {
                    continue;
                }

                $uf = strtoupper(trim((string) ($bloco['uf'] ?? '')));

                if ($uf !== '' && ! isset($buscas[$fonte]['ufs'][$uf])) {
                    $buscas[$fonte]['ufs'][$uf] = [
                        'consultado_em' => $resultado->consultado_em,
                        'registros' => (int) ($bloco['total_registros'] ?? 0),
                    ];
                }
            }
        }

        return $buscas;
    }

    /**
     * Resultados do alvo que contenham QUALQUER fonte de descoberta patrimonial, do mais recente
     * para o mais antigo. Query única de `coberturaDoAlvo()` e `buscasPorFonte()` — as duas
     * perguntam sobre o mesmo acervo, e um `whereHas` divergente entre elas faria a recomendação
     * contradizer a declaração de cobertura na mesma tela.
     */
    private function buscasPatrimoniais(int $userId, string $alvoTipo, string $documento): \Illuminate\Database\Eloquent\Builder
    {
        $coluna = $alvoTipo === BemEncontrado::ALVO_PARTICIPANTE ? 'participante' : 'cliente';

        return ConsultaResultado::query()
            ->whereHas($coluna, function ($q) use ($userId, $documento) {
                $q->where('user_id', $userId)
                    ->whereRaw("regexp_replace(coalesce(documento, ''), '\\D', '', 'g') = ?", [$documento]);
            })
            ->whereRaw('jsonb_exists_any(resultado_dados, ?)', ['{'.implode(',', self::FONTES_BUSCA_PATRIMONIAL).'}'])
            ->orderByDesc('consultado_em')
            ->orderByDesc('id');
    }

    /**
     * Declaração de cobertura da busca — o que foi consultado e, principalmente, o que NÃO foi.
     *
     * Isto não é texto decorativo: é a diferença entre "não localizamos bens nas bases X, Y e Z" e
     * "esta pessoa não tem bens". A segunda frase o produto nunca pode dizer, e a única forma de
     * não dizer por omissão é declarar a cobertura na mesma tela do resultado.
     *
     * @param  array<string, mixed>  $resultadoDados
     * @return array<string, mixed>
     */
    public function cobertura(array $resultadoDados): array
    {
        $consultadas = [];
        $naoConsultadas = [];
        $paginacaoParcial = [];

        // A prévia é vendida sozinha, por UF; o kit barato é outro lote. Exigir as fontes do kit
        // num resultado da prévia faria toda busca urbana aparecer "incompleta" por construção.
        $fontesEsperadas = array_key_exists('pesquisa_previa_bens', $resultadoDados)
            ? ['pesquisa_previa_bens']
            : self::FONTES_DESCOBERTA;

        foreach ($fontesEsperadas as $fonte) {
            $bloco = $resultadoDados[$fonte] ?? null;

            if (is_array($bloco) && $this->blocoUtilizavel($bloco)) {
                $consultadas[] = $fonte;

                if (($bloco['tem_mais_paginas'] ?? false) === true) {
                    $paginacaoParcial[] = $fonte;
                }

                continue;
            }

            $naoConsultadas[$fonte] = is_array($bloco)
                ? ($bloco['mensagem'] ?? 'A fonte não respondeu nesta busca.')
                : self::MOTIVO_FORA_DA_BUSCA;
        }

        return [
            'consultadas' => $consultadas,
            'nao_consultadas' => $naoConsultadas,
            // Página 1 só: buscar o resto é chamada paga e ação explícita do usuário
            // (regra da paginação sob demanda). Sem este aviso, a lista parece completa.
            'paginacao_parcial' => $paginacaoParcial,
            'completa' => $naoConsultadas === [] && $paginacaoParcial === [],
        ];
    }

    // ------------------------------------------------------------- extratores

    /**
     * ONR — Pesquisa Nacional de Bens: documento entra, matrículas em que ele APARECE saem.
     *
     * 🔴 A prévia consulta o Indicador Pessoal e não informa o papel do pesquisado na matrícula.
     * Pode ser proprietário atual, ex-proprietário, cônjuge, credor ou outra parte. Por isso o
     * vínculo é INDETERMINADO e a confiança é INDICIO; só a matrícula/qualificada pode promover.
     *
     * A identidade registral é CNS + matrícula. Matrícula sozinha se repete entre cartórios e
     * faria dois imóveis diferentes colidirem no índice único de `bens_encontrados`.
     *
     * 🔴 **O tipo é `imovel_matriculado`, nunca `imovel_urbano`.** O registro de imóveis não separa
     * zona: a fazenda e o apartamento são matriculados na mesma serventia, e o contrato do PNB
     * (§1.3 de docs/provedores/onr/onr-ridigital.md) não devolve campo nenhum de zona. Carimbar
     * "urbano" aqui — como se fez até 2026-08-29, em 722 linhas de produção — é a tela concluindo o
     * que a fonte calou. Quando outra base prova a zona, ela entra em `detalhes.zona` pelo
     * `marcarZonaRural()`; até lá, o card diz "zona não informada".
     */
    private function dePesquisaPrevia(array $bloco): array
    {
        $bens = [];

        foreach ((array) ($bloco['imoveis'] ?? []) as $item) {
            if (! is_array($item) || $item === []) {
                continue;
            }

            $matricula = $this->texto($item['matricula'] ?? null);
            $cns = $this->texto($item['cns'] ?? null);
            $cartorio = $this->texto($item['cartorio'] ?? null);
            $identificador = self::identificadorMatricula($cns, $matricula);

            $bens[] = [
                'tipo' => Bem::TIPO_IMOVEL_MATRICULADO,
                'identificador' => $identificador !== '' ? $identificador : $this->hashItem($item),
                'vinculo' => Bem::VINCULO_INDETERMINADO,
                'confianca' => Bem::CONFIANCA_INDICIO,
                'descricao' => implode(' · ', array_filter([
                    $matricula !== null ? 'Matrícula '.$matricula : null,
                    $cartorio,
                ])) ?: null,
                'uf' => $this->uf($item['uf'] ?? $bloco['uf'] ?? null),
                'municipio' => null,
                'detalhes' => $this->limpar($item + [
                    'protocolo' => $bloco['protocolo'] ?? null,
                    'pesquisa_slug' => $bloco['pesquisa_slug'] ?? null,
                    'data_pesquisa' => $bloco['data_pesquisa'] ?? null,
                ]),
            ];
        }

        return $bens;
    }

    /**
     * SPU — ficha dos imóveis da União ocupados pelo alvo.
     *
     * `data[0]` descreve UM imóvel (o primeiro) e `lista_imoveis` traz a relação inteira do
     * titular. Por isso as medidas de `dados` só são coladas no RIP que `identificadores.rip`
     * aponta: espalhá-las pela lista atribuiria a área de um terreno a todos os outros.
     */
    private function deSpuDados(array $bloco): array
    {
        $identificadores = (array) ($bloco['identificadores'] ?? []);
        $dados = (array) ($bloco['dados'] ?? []);
        $ripPrincipal = $this->texto($identificadores['rip'] ?? null);

        $itens = array_values(array_filter(
            (array) ($bloco['imoveis'] ?? []),
            fn ($i) => is_array($i) && $i !== [],
        ));

        $bens = [];
        $vistos = [];

        foreach ($itens as $item) {
            $rip = $this->primeiroTexto($item, ['numero_rip', 'rip', 'rip_imovel', 'numero']);
            $identificador = $rip ?? $this->hashItem($item);
            $vistos[$identificador] = true;

            $bens[] = [
                'tipo' => Bem::TIPO_IMOVEL_UNIAO,
                'identificador' => $identificador,
                'vinculo' => Bem::VINCULO_OCUPANTE,
                'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
                'descricao' => $this->primeiroTexto($item, ['endereco', 'denominacao', 'descricao'])
                    ?? ($rip !== null ? 'Imóvel da União RIP '.$rip : null),
                'uf' => $this->uf($item['uf'] ?? null),
                'municipio' => $this->primeiroTexto($item, ['municipio', 'cidade']),
                'detalhes' => $this->limpar($item),
            ]
                // As medidas de `dados` pertencem ao imóvel principal, e só a ele.
                + ($rip !== null && $rip === $ripPrincipal ? $this->medidaSpu($dados) : []);
        }

        // Origem devolveu ficha sem a relação: o imóvel principal ainda é um bem.
        if ($ripPrincipal !== null && ! isset($vistos[$ripPrincipal])) {
            $bens[] = [
                'tipo' => Bem::TIPO_IMOVEL_UNIAO,
                'identificador' => $ripPrincipal,
                'vinculo' => Bem::VINCULO_OCUPANTE,
                'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
                'descricao' => $this->texto($dados['endereco'] ?? null)
                    ?? $this->texto($identificadores['denominacao_area'] ?? null)
                    ?? 'Imóvel da União RIP '.$ripPrincipal,
                'uf' => null,
                'municipio' => null,
                'detalhes' => $this->limpar([
                    'tipo_ocupacao' => $dados['tipo_ocupacao'] ?? null,
                    'natureza_terreno' => $dados['natureza_terreno'] ?? null,
                    'situacao' => $dados['situacao'] ?? null,
                    'responsavel' => $dados['responsavel'] ?? null,
                    'numero_processo' => $identificadores['numero_processo'] ?? null,
                ]),
            ] + $this->medidaSpu($dados);
        }

        return $bens;
    }

    /** Um bem por inscrição. O tipo só sai quando o próprio endereço diz que é apartamento. */
    private function deImoveisIptu(array $bloco): array
    {
        return array_map(fn (array $i) => [
            'tipo' => Bem::TIPO_IMOVEL_IPTU,
            // A numeração é de cada prefeitura: a cidade entra na chave.
            'identificador' => mb_strtolower(($i['uf'] ?? '').':'.\Illuminate\Support\Str::slug($i['municipio'] ?? '')).':'.$i['inscricao_imobiliaria'],
            'vinculo' => Bem::VINCULO_CONTRIBUINTE,
            'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
            'descricao' => $this->texto($i['endereco'] ?? null),
            'uf' => $this->uf($i['uf'] ?? null),
            'municipio' => $this->texto($i['municipio'] ?? null),
            'detalhes' => $this->limpar($i + [
                'endereco_partes' => ImoveisIptuFonte::partes((string) ($i['endereco'] ?? '')),
                'tipo_imovel' => preg_match('/\b(APTO?|AP|APARTAMENTO)\b/iu', (string) ($i['endereco'] ?? '')) === 1 ? 'apartamento' : null,
            ]),
        ], array_values(array_filter((array) ($bloco['imoveis'] ?? []), fn ($i) => is_array($i) && filled($i['inscricao_imobiliaria'] ?? null))));
    }

    /** SPU — certidão. Mesmo imóvel da ficha, com UF/município explícitos e documento oponível. */
    private function deSpuCertidao(array $bloco): array
    {
        // Falha de emissão não descreve patrimônio nenhum (`conseguiu_emitir_certidao_negativa`
        // false sem código de controle vira INDETERMINADO na fonte).
        if (($bloco['status'] ?? null) === 'INDETERMINADO') {
            return [];
        }

        $bens = [];
        $vistos = [];
        $ripPrincipal = $this->texto($bloco['rip'] ?? null);

        foreach ((array) ($bloco['imoveis_do_titular'] ?? []) as $item) {
            if (! is_array($item) || $item === []) {
                continue;
            }

            $rip = $this->primeiroTexto($item, ['numero_rip', 'rip', 'numero']);
            $identificador = $rip ?? $this->hashItem($item);
            $vistos[$identificador] = true;

            $bens[] = [
                'tipo' => Bem::TIPO_IMOVEL_UNIAO,
                'identificador' => $identificador,
                'vinculo' => Bem::VINCULO_OCUPANTE,
                'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
                'descricao' => $this->primeiroTexto($item, ['endereco', 'denominacao'])
                    ?? ($rip !== null ? 'Imóvel da União RIP '.$rip : null),
                'uf' => $this->uf($item['uf'] ?? null),
                'municipio' => $this->primeiroTexto($item, ['municipio', 'cidade']),
                'detalhes' => $this->limpar($item),
            ];
        }

        if ($ripPrincipal !== null && ! isset($vistos[$ripPrincipal])) {
            $bens[] = [
                'tipo' => Bem::TIPO_IMOVEL_UNIAO,
                'identificador' => $ripPrincipal,
                'vinculo' => Bem::VINCULO_OCUPANTE,
                'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
                'descricao' => $this->texto($bloco['endereco'] ?? null)
                    ?? 'Imóvel da União RIP '.$ripPrincipal,
                'uf' => $this->uf($bloco['uf'] ?? null),
                'municipio' => $this->texto($bloco['municipio'] ?? null),
                'medida_tipo' => Bem::MEDIDA_AREA_M2,
                'medida_valor' => $this->numero($bloco['area_total_uniao'] ?? null),
                'detalhes' => $this->limpar([
                    'regime_utilizacao' => $bloco['regime_utilizacao'] ?? null,
                    'natureza' => $bloco['natureza'] ?? null,
                    'conceituacao' => $bloco['conceituacao'] ?? null,
                    'fracao_ideal' => $bloco['fracao_ideal'] ?? null,
                    'area_total_terreno' => $bloco['area_total_terreno'] ?? null,
                    'responsavel' => $bloco['responsavel'] ?? null,
                    'certidao_codigo' => $bloco['certidao_codigo'] ?? null,
                ]),
            ];
        }

        return $bens;
    }

    /**
     * INCRA/SIGEF — parcelas rurais certificadas.
     *
     * ⚠️ O shape de `parcelas` NÃO foi confirmado por smoke com alvo que tenha parcela (a fonte
     * está no ar, mas todo alvo testado até aqui deu 612/nada consta). Por isso a leitura é por
     * tentativa de chave, e uma parcela sem código conhecido vira um bem com identificador
     * derivado do próprio item — perder a linha seria pior: o usuário pagou por ela.
     */
    private function deSigef(array $bloco): array
    {
        if (($bloco['nada_consta'] ?? false) === true) {
            return [];
        }

        $bens = [];

        foreach ((array) ($bloco['parcelas'] ?? []) as $item) {
            if (! is_array($item) || $item === []) {
                continue;
            }

            $codigo = $this->primeiroTexto($item, [
                'codigo_parcela', 'codigo_imovel', 'codigo', 'numero_parcela', 'parcela',
            ]);

            $area = $this->numero(
                $item['area'] ?? $item['area_ha'] ?? $item['area_hectares'] ?? null,
            );

            $bens[] = [
                'tipo' => Bem::TIPO_IMOVEL_RURAL,
                'identificador' => $codigo ?? $this->hashItem($item),
                // Certificação do INCRA georreferencia a parcela e identifica o detentor. Não é
                // registro de propriedade — a matrícula continua no cartório.
                'vinculo' => Bem::VINCULO_DETENTOR,
                'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
                // 🔴 `nome` PRIMEIRO: é o campo que o SIGEF realmente manda (confirmado 2026-08-15).
                // A lista antiga começava em `nome_area` e não tinha `nome`, então TODA parcela
                // rural era gravada sem descrição — a linha do dossiê saía só com o UUID.
                'descricao' => $this->primeiroTexto($item, [
                    'nome', 'nome_area', 'denominacao', 'nome_imovel', 'imovel', 'descricao',
                ]),
                'uf' => $this->uf($item['uf'] ?? $item['estado'] ?? null),
                'municipio' => $this->primeiroTexto($item, ['municipio', 'cidade']),
                'medida_tipo' => $area !== null ? Bem::MEDIDA_AREA_HA : null,
                'medida_valor' => $area,
                'detalhes' => $this->limpar($item),
            ];
        }

        return $bens;
    }

    /**
     * SIGEF — detalhe de UMA parcela. Não cria bem novo: **enriquece** o que a `sigef_parcelas` já
     * achou, porque devolve o mesmo `codigo_parcela` como identificador e o `persistir()` casa por
     * (alvo, tipo, identificador).
     *
     * O que ele acrescenta é justamente o que faltava para pedir a matrícula: `municipio` e `uf`
     * (a descoberta não traz nenhum dos dois) e o cartório.
     *
     * 🔴 Continua `REGISTRO_OFICIAL`, nunca `CONFIRMADO`. Quem lê a matrícula é a matrícula — aqui
     * é o INCRA dizendo o que sabe sobre o vínculo registral, e ele mesmo admite quando não
     * confirma. Promover aqui furaria a regra 1 e a trava de não-rebaixamento faria a mentira
     * grudar (confiança promovida não volta atrás).
     */
    private function deSigefDetalhe(array $bloco): array
    {
        $codigo = $this->primeiroTexto($bloco, ['codigo_parcela', 'codigo_imovel']);
        if ($codigo === null) {
            return [];
        }

        $area = $this->numero($bloco['area'] ?? null);

        return [[
            'tipo' => Bem::TIPO_IMOVEL_RURAL,
            'identificador' => $codigo,
            'vinculo' => Bem::VINCULO_DETENTOR,
            'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
            'descricao' => $this->primeiroTexto($bloco, ['denominacao']),
            'uf' => $this->uf($bloco['uf'] ?? null),
            'municipio' => $this->primeiroTexto($bloco, ['municipio']),
            'medida_tipo' => $area !== null ? Bem::MEDIDA_AREA_HA : null,
            'medida_valor' => $area,
            // A matrícula viaja SEMPRE com a situação do registro ao lado — número sozinho seria
            // lido como "é só pedir", e "Não confirmado" significa que pode não corresponder.
            'detalhes' => $this->limpar([
                'cartorio' => $bloco['cartorio'] ?? null,
                'matricula' => $bloco['matricula'] ?? null,
                'cns' => $bloco['cns'] ?? null,
                // 🔴 O código do imóvel no SNCR (`area_georreferenciada.codigo_imovel`), que é OUTRO
                // identificador: não é o `codigo_parcela` do SIGEF nem a matrícula. Ele só existe
                // aqui — a descoberta (`sigef_parcelas`) não o traz —, e é o que torna o CCIR
                // pedível. Enquanto ficava só como fallback do `identificador`, o detalhe pago
                // gravava o dado e a tela não tinha como oferecer o passo seguinte.
                'codigo_imovel' => $bloco['codigo_imovel'] ?? null,
                'registro_situacao' => $bloco['registro_situacao'] ?? null,
                'registro_confirmado' => $bloco['registro_confirmado'] ?? null,
                'situacao_parcela' => $bloco['situacao_parcela'] ?? null,
                'natureza' => $bloco['natureza'] ?? null,
                'detentores' => $bloco['detentores'] ?? null,
            ]),
        ]];
    }

    /**
     * Direct Data — participação societária vira bem da classe `empresa`.
     *
     * Quota é penhorável (art. 1.026 CC, art. 861 CPC) e, em execução contra devedor urbano,
     * costuma ser o ÚNICO patrimônio que as outras quatro fontes não alcançam.
     *
     * 🔴 **`INDICIO`, nunca `REGISTRO_OFICIAL`.** É base revendida (`Fornecedor Externo`), sem
     * comprovante — a prova da participação é a ficha da junta comercial. Marcar como registro
     * oficial aqui equipararia um agregador ao cadastro da JUCESP, e a trava de não-rebaixamento
     * faria a mentira grudar (confiança promovida não volta atrás).
     *
     * ⚠️ **Vínculo encerrado NÃO vira bem.** `ativo === false` é ex-participação: não é patrimônio
     * hoje. Continua valendo como prova de fraude à execução, mas isso é a trilha do dossiê, não
     * uma linha de bem — listar como bem faria a tela somar patrimônio que o devedor não tem.
     * Ausência do campo (`null`) é "não sei" e entra, porque omitir bem existente é pior.
     */
    private function deVinculosSocietarios(array $bloco): array
    {
        $bens = [];

        foreach ((array) ($bloco['relacionamentos'] ?? []) as $item) {
            if (! is_array($item) || ($item['ativo'] ?? null) === false) {
                continue;
            }

            $documento = Documento::normalizar((string) ($item['documento'] ?? '')) ?? '';

            // Só PJ é bem: CNPJ tem 14 dígitos. Um CPF no grafo é pessoa relacionada (sócio do
            // sócio), que interessa como REDE, não como patrimônio do alvo.
            if (strlen($documento) !== 14) {
                continue;
            }

            $cargo = $this->primeiroTexto((array) ($item['historicos'][0] ?? []), ['cargo']);

            $bens[] = [
                'tipo' => Bem::TIPO_EMPRESA,
                'identificador' => $documento,
                // O cargo decide: o grafo devolve, na MESMA lista, quem tem cota e quem só
                // administra. Gravar `socio` para os dois afirma participação no capital que a
                // origem não afirmou — em execução, cota se penhora e cargo não.
                'vinculo' => Bem::vinculoPorQualificacao($cargo) ?? Bem::VINCULO_SOCIO,
                'confianca' => Bem::CONFIANCA_INDICIO,
                // Junta só o que existe: sem isto, nome ausente devolvia `" · Sócio"` (separador
                // solto) e ambos ausentes devolviam `""` — que o guard de `persistir()` não filtra
                // (só pula `null`) e apagaria a descrição vinda de outra fonte.
                'descricao' => implode(' · ', array_filter([
                    $this->primeiroTexto($item, ['nome']),
                    $cargo,
                ])) ?: null,
                'uf' => null,
                'municipio' => null,
                // Sem valor: participação societária não tem cifra sem o contrato social e o
                // balanço. Inventar número em tela paga é o defeito que o BCB já ensinou.
                'medida_tipo' => null,
                'medida_valor' => null,
                'detalhes' => $this->limpar([
                    'nivel' => $item['nivel'] ?? null,
                    'cargo' => $cargo,
                    'historicos' => $item['historicos'] ?? null,
                    'data_abertura' => $item['data_abertura'] ?? null,
                    'baixada' => $item['baixada'] ?? null,
                    'recuperacao_judicial' => $item['recuperacao_judicial'] ?? null,
                    // Endereço compartilhado com o alvo é indício de confusão patrimonial (IDPJ).
                    'endereco' => $item['endereco'] ?? null,
                ]),
            ];
        }

        return $bens;
    }

    /**
     * Dump da RFB — participação societária, ativa e encerrada.
     *
     * Duas diferenças em relação à `vinculos_societarios` da Direct Data, e as duas aparecem na
     * linha: aqui a empresa vem pela RAIZ do CNPJ (a matriz é calculada, ordem 0001 + verificadores),
     * e a saída é datada por COMPETÊNCIA, porque sai do diff entre snapshots mensais.
     */
    private function deParticipacaoSocietaria(array $bloco): array
    {
        $bens = [];

        foreach (['participacoes' => false, 'encerradas' => true] as $chave => $encerrada) {
            foreach ((array) ($bloco[$chave] ?? []) as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $cnpj = Documento::normalizar((string) ($item['cnpj'] ?? '')) ?? '';

                if (strlen($cnpj) !== 14) {
                    continue;
                }

                // A qualificação publicada é quem separa sócio de administrador; a lista de
                // encerradas só diz que a pessoa saiu, então o papel encerrado segue o papel.
                $papel = Bem::vinculoPorQualificacao($item['qualificacao_descricao'] ?? null) ?? Bem::VINCULO_SOCIO;
                $vinculo = $encerrada ? Bem::vinculoEncerrado($papel) : $papel;

                $bens[] = [
                    'tipo' => Bem::TIPO_EMPRESA,
                    'identificador' => $cnpj,
                    'vinculo' => $vinculo,
                    // Sempre indício: o CPF do sócio vem mascarado na origem e o casamento é
                    // máscara + nome. Quem promove para prova é a ficha da junta comercial.
                    'confianca' => Bem::CONFIANCA_INDICIO,
                    'descricao' => implode(' · ', array_filter([
                        $item['razao_social'] ?? null,
                        $item['qualificacao_descricao'] ?? null,
                    ])) ?: null,
                    'uf' => $item['uf'] ?? null,
                    'municipio' => $item['municipio'] ?? null,
                    'medida_tipo' => null,
                    'medida_valor' => null,
                    'detalhes' => $this->limpar([
                        'cnpj_basico' => $item['cnpj_basico'] ?? null,
                        'qualificacao' => $item['qualificacao'] ?? null,
                        'qualificacao_descricao' => $item['qualificacao_descricao'] ?? null,
                        'data_entrada' => $item['data_entrada'] ?? null,
                        'saida_detectada_em' => $item['saida_detectada_em'] ?? null,
                        'situacao_cadastral' => $item['situacao_cadastral'] ?? null,
                        'faixa_etaria_socio' => $item['faixa_etaria'] ?? null,
                        'competencia' => $bloco['competencia'] ?? null,
                        // Ficha da empresa, que passou a vir na consulta em 2026-08-20 (a chamada
                        // à minhareceita sempre existiu; o aproveitamento dela, não). Aqui ela
                        // decide se vale penhorar: capital e porte dimensionam o alvo, e
                        // `total_socios` diz se a cota é de um dono só ou de um quadro.
                        'nome_fantasia' => $item['nome_fantasia'] ?? null,
                        'natureza_juridica' => $item['natureza_juridica'] ?? null,
                        'porte' => $item['porte'] ?? null,
                        'capital_social' => $item['capital_social'] ?? null,
                        'data_inicio_atividade' => $item['data_inicio_atividade'] ?? null,
                        'data_situacao_cadastral' => $item['data_situacao_cadastral'] ?? null,
                        'matriz_filial' => $item['matriz_filial'] ?? null,
                        'cnae_principal' => $item['cnae_principal'] ?? null,
                        'endereco' => $item['endereco'] ?? null,
                        'total_socios' => $item['total_socios'] ?? null,
                        // 🔴 Quem MAIS está no quadro. Vem de graça na mesma resposta da
                        // minhareceita e é o campo que transforma a linha de "o alvo tem uma
                        // empresa" em material de trabalho: sócio oculto, cônjuge no quadro,
                        // laranja repetido entre empresas do mesmo alvo. Ficava no
                        // `resultado_dados` e morria aqui, sem nunca chegar ao dossiê.
                        'socios' => $item['socios'] ?? null,
                        // Booleanos ficam fora de qualquer default `?: null`: `false` é resposta
                        // ("não é do Simples"), e `limpar()` só descarta null/''/[].
                        'simples_nacional' => $item['simples_nacional'] ?? null,
                        'mei' => $item['mei'] ?? null,
                    ]),
                ];
            }
        }

        return $bens;
    }

    /** INPI — marcas do titular. Só a página 1 (paginação é chamada paga). */
    private function deInpi(array $bloco): array
    {
        if (($bloco['nada_consta'] ?? false) === true) {
            return [];
        }

        $bens = [];

        foreach ((array) ($bloco['registros'] ?? []) as $item) {
            if (! is_array($item) || $item === []) {
                continue;
            }

            $numero = $this->primeiroTexto($item, ['numero', 'registro', 'processo']);
            $marca = $this->texto($item['marca'] ?? null);

            $bens[] = [
                'tipo' => Bem::TIPO_MARCA,
                'identificador' => $numero ?? $this->hashItem($item),
                'vinculo' => Bem::VINCULO_TITULAR,
                'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
                'descricao' => $marca !== null
                    ? 'Marca '.$marca.($this->texto($item['classe'] ?? null) !== null
                        ? ' · classe '.$this->texto($item['classe'])
                        : '')
                    : null,
                'uf' => null,
                'municipio' => null,
                'detalhes' => $this->limpar($item),
            ];
        }

        return $bens;
    }

    /**
     * Banco Central — valores a receber.
     *
     * A origem devolve APENAS a existência: sem valor, sem instituição, sem conta. Por isso o bem
     * é único (identificador vazio), sem medida, e a descrição diz o que falta — prometer cifra
     * aqui seria inventar número em tela paga.
     */
    private function deBcb(array $bloco): array
    {
        if (($bloco['possui_valores_receber'] ?? false) !== true) {
            return [];
        }

        return [[
            'tipo' => Bem::TIPO_CREDITO,
            'identificador' => '',
            'vinculo' => Bem::VINCULO_TITULAR,
            'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
            'descricao' => 'Valores a receber no Banco Central: o SVR confirma a existência, '
                .'mas não informa valor nem instituição. O resgate é feito pelo próprio titular '
                .'em valoresareceber.bcb.gov.br.',
            'uf' => null,
            'municipio' => null,
            'detalhes' => $this->limpar(['mensagem' => $bloco['mensagem'] ?? null]),
        ]];
    }

    /**
     * Histórico Veicular Nacional (Direct Data) — veículos ligados ao CPF/CNPJ.
     *
     * 🔴 **`vinculo` é INDETERMINADO por contrato da origem, e isso não é conservadorismo: é o que
     * a base devolve.** Não há campo de status nem de data — o nome do endpoint diz "Histórico", e
     * um carro que o alvo vendeu em 2019 chega na mesma relação de um que ele dirige hoje. Cravar
     * `proprietario` aqui faria a tela afirmar propriedade atual sobre um retrato anual, que é a
     * classe de defeito que a regra 1 do docblock desta classe proíbe.
     *
     * `confianca` é INDÍCIO, não REGISTRO_OFICIAL, porque a origem é Fornecedor Externo (base
     * revendida) — não é o cadastro oficial da classe de bem, que seria o RENAVAM. A promoção para
     * cadastro oficial existe e custa: `ConsultaVeicularEstadual` entra pela PLACA que esta linha
     * descobriu e volta com restrição, gravame e RENAJUD.
     *
     * O identificador é a PLACA; o chassi entra como reserva porque sobrevive à troca de placa e é
     * o que resta quando a origem omite a placa (Mercosul recente costuma vir vazia em base anual).
     */
    private function deHistoricoVeicular(array $bloco): array
    {
        if (($bloco['nada_consta'] ?? false) === true) {
            return [];
        }

        $bens = [];

        foreach ((array) ($bloco['registros'] ?? []) as $item) {
            if (! is_array($item) || $item === []) {
                continue;
            }

            // 🔴 A placa é a CHAVE do bem, e chave precisa ser canônica: `OOU-3291` da base anual
            // e `OOU3291` que o registro devolve são o mesmo carro, e guardá-los diferentes criaria
            // duas linhas para um veículo só — a confirmação nunca encontraria o que promover.
            // Sem hífen também é o padrão Mercosul (`ABC1D23`), então a forma canônica é a atual.
            $placa = $this->placaCanonica($this->primeiroTexto($item, ['placa']))
                ?? $this->primeiroTexto($item, ['placa', 'chassi']);
            $modelo = $this->texto($item['marca_modelo'] ?? null);
            // `ano` é o ano do VEÍCULO (medido no lote 401). `ano_competencia` é como a fonte
            // gravava antes dessa medição — lido aqui para o resultado 1291, já pago, não perder o
            // ano na relação de bens.
            $ano = $this->primeiroTexto($item, ['ano', 'ano_competencia']);

            $bens[] = [
                'tipo' => Bem::TIPO_VEICULO,
                'identificador' => $placa ?? $this->hashItem($item),
                'vinculo' => Bem::VINCULO_INDETERMINADO,
                'confianca' => Bem::CONFIANCA_INDICIO,
                // O ano entra na DESCRIÇÃO, não só nos detalhes: é a linha que o usuário lê na
                // relação de bens, e modelo sem ano não distingue dois carros do mesmo alvo.
                'descricao' => $modelo !== null
                    ? $modelo.($ano !== null ? ' · '.$ano : '')
                    : null,
                'uf' => $this->texto($item['uf'] ?? null),
                'municipio' => $this->texto($item['municipio'] ?? null),
                'detalhes' => $this->limpar($item),
            ];
        }

        return $bens;
    }

    /**
     * Confirmação de proprietário pela PLACA (`confirmacao_veicular`, bot `/placa`).
     *
     * 🔴 **É a única fonte do serviço que não descobre bem nenhum — ela JULGA um bem já
     * descoberto.** Entra pela placa que a `historico_veicular` devolveu e responde a pergunta que
     * aquela base não responde: o carro ainda é do alvo? Por isso o bem sai daqui com a MESMA
     * chave (tipo + identificador) do bem que já existe: `persistir()` casa por essa chave e
     * promove a linha no lugar, em vez de criar uma segunda.
     *
     * A regra de veredito é uma comparação de documento, e só:
     *
     * - dono de hoje **é** o alvo → `proprietario` + `REGISTRO_OFICIAL`. O cadastro de veículos
     *   daquela UF diz que o bem está no nome dele. É patrimônio, e é penhorável salvo restrição.
     * - dono de hoje **é outro** → `ex_proprietario` + `REGISTRO_OFICIAL`. Foi o que a medição de
     *   2026-08-27 encontrou nos três carros de um alvo real: a base anual ligava as três placas ao
     *   CPF, e as três já estavam em nome de terceiros.
     * - não deu para comparar (alvo desconhecido, ou a origem não nomeou o dono) → o bem fica como
     *   estava, `INDETERMINADO` + `INDICIO`. **Não promover é a resposta certa aqui**: o
     *   `rebaixaria` de `persistir()` protege contra perder um veredito mais forte, mas nada
     *   protegeria contra um veredito INVENTADO.
     *
     * ⚠️ `REGISTRO_OFICIAL` e não `CONFIRMADO`: o dado nasce no Detran mas chega por agregador
     * privado, sem comprovante anexável. `CONFIRMADO` é reservado a vínculo verificado em registro
     * com fé pública — aqui, prova é o prontuário do Detran, não esta tela.
     *
     * @return array<int, array<string, mixed>>
     */
    private function deConfirmacaoVeicular(array $bloco, ?string $documentoAlvo): array
    {
        $placa = $this->placaCanonica($this->texto($bloco['placa'] ?? null));

        // Sem placa não há chave, e sem chave o bem não casa com o que a descoberta gravou.
        // Criar uma linha órfã por hash seria pior que não gravar: o carro apareceria duas vezes.
        if ($placa === null) {
            return [];
        }

        $doAlvo = $this->digitos($documentoAlvo);
        $doDono = $this->digitos($this->texto($bloco['proprietario_documento'] ?? null));
        $doPossuidor = $this->digitos($this->texto($bloco['possuidor_documento'] ?? null));

        // 🔴 Possuidor não é ex-dono. Leasing e alienação fiduciária põem o banco como
        // proprietário e quem está com o carro como possuidor; sem este braço o alvo possuidor
        // caía no `default` e a tela afirmava que ele JÁ FOI dono. É o `detentor` que a
        // associação manual de placa e o canvas já usam para o mesmo papel.
        [$vinculo, $confianca] = match (true) {
            $doAlvo === null || $doDono === null => [Bem::VINCULO_INDETERMINADO, Bem::CONFIANCA_INDICIO],
            $doAlvo === $doDono => [Bem::VINCULO_PROPRIETARIO, Bem::CONFIANCA_REGISTRO_OFICIAL],
            $doAlvo === $doPossuidor => [Bem::VINCULO_DETENTOR, Bem::CONFIANCA_REGISTRO_OFICIAL],
            default => [Bem::VINCULO_EX_PROPRIETARIO, Bem::CONFIANCA_REGISTRO_OFICIAL],
        };

        $modelo = $this->texto($bloco['marca_modelo'] ?? null);
        $ano = $this->texto($bloco['ano_modelo'] ?? null) ?? $this->texto($bloco['ano_fabricacao'] ?? null);

        return [[
            'tipo' => Bem::TIPO_VEICULO,
            'identificador' => $placa,
            'vinculo' => $vinculo,
            'confianca' => $confianca,
            'descricao' => $modelo !== null ? $modelo.($ano !== null ? ' · '.$ano : '') : null,
            // A confirmação SABE onde o carro está registrado; a descoberta por CPF não devolveu
            // nem UF nem município nos três veículos medidos. É dado novo, não repetição.
            'uf' => $this->texto($bloco['uf'] ?? null),
            'municipio' => $this->texto($bloco['municipio'] ?? null),
            'detalhes' => $this->limpar([
                'proprietario_nome' => $this->texto($bloco['proprietario_nome'] ?? null),
                'proprietario_documento' => $doDono,
                'possuidor_nome' => $this->texto($bloco['possuidor_nome'] ?? null),
                'possuidor_documento' => $this->digitos($this->texto($bloco['possuidor_documento'] ?? null)),
                // Teto da posse atual — o CRV é reemitido em transferência, mas também em segunda
                // via e mudança de município. Datar a VENDA com ele seria afirmar o que o campo não
                // afirma; o nome da chave preserva a ressalva para quem ler o jsonb daqui a um ano.
                'emissao_ultimo_crv' => $this->texto($bloco['emissao_ultimo_crv'] ?? null),
                'atualizado_em' => $this->texto($bloco['atualizado_em'] ?? null),
                'restricoes' => (array) ($bloco['restricoes'] ?? []) ?: null,
                // 🔴 `situacao` e `origem` são chaves OCULTAS em `DetalhesBem` (a primeira é
                // situação CADASTRAL de empresa, a segunda é plumbing). Gravadas com esses nomes,
                // sumiriam da tela em silêncio — o mesmo modo de falha das chaves sem rótulo.
                'situacao_veiculo' => $this->texto($bloco['situacao'] ?? null),
                'origem_veiculo' => $this->texto($bloco['origem'] ?? null),
                'placa' => $placa,
                'chassi' => $this->texto($bloco['chassi'] ?? null),
                'renavam' => $this->texto($bloco['renavam'] ?? null),
                'marca_modelo' => $modelo,
                'ano_fabricacao' => $this->texto($bloco['ano_fabricacao'] ?? null),
                'ano_modelo' => $this->texto($bloco['ano_modelo'] ?? null),
                'cor' => $this->texto($bloco['cor'] ?? null),
                'tipo_veiculo' => $this->texto($bloco['tipo_veiculo'] ?? null),
                'especie' => $this->texto($bloco['especie'] ?? null),
                'combustivel' => $this->texto($bloco['combustivel'] ?? null),
            ]),
        ]];
    }

    // --------------------------------------------------------------- auxílio

    /** Bloco que descreve resultado utilizável? Falha, indisponibilidade e erro não geram bem. */
    private function blocoUtilizavel(array $bloco): bool
    {
        // 🔴 `NAO_ENCONTRADO` é consulta CONCLUÍDA: a origem respondeu "não há cadastro". Tratá-lo
        // como não-utilizável fazia a cobertura declarar "a fonte não foi incluída nesta busca"
        // sobre uma fonte que rodou e foi paga — a mesma leitura errada que pintava o card de
        // cinza. Ausência de CADASTRO não é ausência de RESPOSTA.
        $statusConsulta = $bloco['status_consulta'] ?? null;
        if ($statusConsulta !== null && ! in_array($statusConsulta, ['SUCESSO', 'NAO_ENCONTRADO'], true)) {
            return false;
        }

        return ($bloco['status'] ?? null) !== 'INDISPONIVEL';
    }

    /** Área da União é o número que importa na SPU: é sobre ela que incidem foro e laudêmio. */
    private function medidaSpu(array $dados): array
    {
        $area = $this->numero($dados['area_terreno_uniao'] ?? $dados['area_terreno_total'] ?? null);

        return $area === null ? [] : [
            'medida_tipo' => Bem::MEDIDA_AREA_M2,
            'medida_valor' => $area,
        ];
    }

    /**
     * Dois extratores podem descrever o MESMO bem (a ficha e a certidão da SPU devolvem o mesmo
     * RIP). Colapsa por (tipo, identificador) e mantém a leitura mais forte, completando os campos
     * vazios com o que a outra trouxe.
     */
    private function deduplicar(array $bens): array
    {
        $porChave = [];

        foreach ($bens as $bem) {
            $chave = $bem['tipo'].'|'.$bem['identificador'];

            if (! isset($porChave[$chave])) {
                $porChave[$chave] = $bem;

                continue;
            }

            $atual = $porChave[$chave];
            $vence = Bem::forca($bem['confianca']) > Bem::forca($atual['confianca']) ? $bem : $atual;
            $perde = $vence === $bem ? $atual : $bem;

            foreach (['descricao', 'uf', 'municipio', 'medida_tipo', 'medida_valor', 'consultado_em'] as $campo) {
                if (($vence[$campo] ?? null) === null && ($perde[$campo] ?? null) !== null) {
                    $vence[$campo] = $perde[$campo];
                }
            }

            // 🔴 No EMPATE de confiança, quem entrou depois (o aprofundamento) tem o dado melhor.
            // `sigef_parcelas` e `sigef_detalhes_parcela` são os dois REGISTRO_OFICIAL e trazem a
            // MESMA chave `matricula` — mas a da descoberta vem suja (`"4528 (1 de 12)"`) e a do
            // detalhe vem limpa (`"4528"`). Com o merge dando prioridade ao vencedor do `>`, que no
            // empate é o PRIMEIRO, a suja voltava por cima e ia parar no pedido de matrícula.
            $empate = Bem::forca($bem['confianca']) === Bem::forca($atual['confianca']);
            $detalhesPrioritarios = $empate ? $bem : $vence;
            $detalhesBase = $detalhesPrioritarios === $bem ? $atual : $perde;

            $vence['detalhes'] = array_merge(
                (array) ($detalhesBase['detalhes'] ?? []),
                (array) ($detalhesPrioritarios['detalhes'] ?? []),
            );

            $porChave[$chave] = $vence;
        }

        return array_values($porChave);
    }

    /** Garante as chaves e os tipos que a persistência e a view esperam. */
    private function normalizarLinha(array $bem): array
    {
        return [
            'tipo' => (string) $bem['tipo'],
            'identificador' => mb_substr(trim((string) ($bem['identificador'] ?? '')), 0, 120),
            'vinculo' => (string) ($bem['vinculo'] ?? Bem::VINCULO_INDETERMINADO),
            'confianca' => (string) ($bem['confianca'] ?? Bem::CONFIANCA_INDICIO),
            'descricao' => $bem['descricao'] === null ? null : mb_substr((string) $bem['descricao'], 0, 255),
            'uf' => $bem['uf'] ?? null,
            'municipio' => $bem['municipio'] === null ? null : mb_substr((string) $bem['municipio'], 0, 120),
            'medida_tipo' => $bem['medida_tipo'] ?? null,
            'medida_valor' => $bem['medida_valor'] ?? null,
            'fonte' => (string) ($bem['fonte'] ?? ''),
            'consultado_em' => $bem['consultado_em'] ?? null,
            'detalhes' => $bem['detalhes'] ?? null,
        ];
    }

    private function texto(mixed $valor): ?string
    {
        if (is_array($valor)) {
            return null;
        }

        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }

    /**
     * Forma canônica da placa: caixa alta, sem hífen, e só quando ela É uma placa.
     *
     * Devolve `null` para o que não casa com `AAA9999`/`AAA9A99` — texto qualquer não vira chave de
     * bem, senão um campo trocado pela origem viraria um "veículo" novo na relação.
     */
    private function placaCanonica(?string $bruto): ?string
    {
        $bruto = trim((string) $bruto);

        return $bruto === '' ? null : ComandoSkynet::Placa->normalizar($bruto);
    }

    /** Só os dígitos, ou `null` — é a forma em que dois documentos se comparam sem falso negativo. */
    private function digitos(?string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor) ?? '';

        return $digitos === '' ? null : $digitos;
    }

    /** Matrícula aceita pontuação na entrada, mas é comparada pelo conteúdo alfanumérico. */
    private function chaveMatricula(?string $matricula): string
    {
        return mb_strtoupper(preg_replace('/[^\pL\pN]/u', '', (string) $matricula) ?? '');
    }

    /** @param  array<int, string>  $chaves */
    private function primeiroTexto(array $item, array $chaves): ?string
    {
        foreach ($chaves as $chave) {
            if (($texto = $this->texto($item[$chave] ?? null)) !== null) {
                return $texto;
            }
        }

        return null;
    }

    private function uf(mixed $valor): ?string
    {
        $uf = strtoupper((string) ($this->texto($valor) ?? ''));

        return preg_match('/^[A-Z]{2}$/', $uf) === 1 ? $uf : null;
    }

    /**
     * Número da origem, que chega tanto como float quanto como "64.802,58" (pt-BR) ou já limpo
     * pelo `normalizado_*` da fonte. Texto que não é número devolve null — área errada em tela de
     * execução é pior que área ausente.
     */
    private function numero(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }

        $texto = $this->texto($valor);
        if ($texto === null) {
            return null;
        }

        $limpo = preg_replace('/[^\d,.\-]/', '', $texto) ?? '';
        if ($limpo === '' || ! preg_match('/\d/', $limpo)) {
            return null;
        }

        // "64.802,58" → milhar com ponto e decimal com vírgula; "64802.58" → decimal com ponto.
        if (str_contains($limpo, ',')) {
            $limpo = str_replace(['.', ','], ['', '.'], $limpo);
        }

        return is_numeric($limpo) ? (float) $limpo : null;
    }

    /**
     * Identificador derivado do item quando a origem não trouxe código. Necessário porque a unique
     * colapsa por (tipo, identificador): sem isto, duas parcelas rurais sem código virariam uma só.
     */
    private function hashItem(array $item): string
    {
        ksort($item);

        return 'ref:'.substr(sha1((string) json_encode($item)), 0, 16);
    }

    /** @return array<string, mixed>|null */
    private function limpar(array $item): ?array
    {
        $limpo = array_filter(
            $item,
            fn ($v) => $v !== null && $v !== '' && $v !== [],
        );

        return $limpo === [] ? null : $limpo;
    }
}
