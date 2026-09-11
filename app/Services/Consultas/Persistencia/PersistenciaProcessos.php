<?php

namespace App\Services\Consultas\Persistencia;

use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Models\ProcessoMovimentacao;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use App\Services\Monitoramento\NotificadorAlteracoes;
use App\Services\Monitoramento\NotificadorMovimentacoes;
use App\Services\Monitoramento\PolosProcesso;
use App\Services\Monitoramento\VinculosProcesso;
use Illuminate\Support\Facades\DB;

/**
 * Persiste o acervo processual e a trilha de movimentações a partir do corpo CRU de uma consulta
 * processual.
 *
 * Lê o cru, e não o resumo normalizado, de propósito: o resumo filtra as coleções aninhadas para
 * não inchar o jsonb de `consulta_resultados` (seriam ~1.300 objetos de petição por página de 25
 * processos). O dado vive aqui, em tabela própria, onde serve ao diff e à timeline.
 *
 * Totalmente agnóstico de tribunal — conversa só pelo contrato `FonteProcessual`. Tribunal novo
 * entra sem uma linha de mudança aqui. Ver docs/produtos/monitoramento-processos/expansao-tribunais.md.
 */
class PersistenciaProcessos
{
    public function __construct(
        private ClassificadorMovimentacao $classificador,
        private NotificadorMovimentacoes $notificador,
        private NotificadorAlteracoes $notificadorAlteracoes,
        private VinculosProcesso $vinculos,
        private PolosProcesso $polos,
    ) {}

    /**
     * @param  array<string,mixed>  $raw  corpo completo da resposta do provedor
     * @param  ?string  $numeroConsultado  o número que foi PERGUNTADO nesta chamada, quando foi
     *                                     uma consulta por número (nunca por documento). É o
     *                                     fallback para o bug medido no TJSP 1º/2º grau: consulta
     *                                     por número devolve o registro completo (movimentações,
     *                                     vara, juiz, valor da causa) mas com o campo `processo`
     *                                     do próprio registro VAZIO — a origem só o preenche
     *                                     quando a busca é por documento. Sem o fallback, o guard
     *                                     de número vazio abaixo descartava dado real e pago.
     * @return array{processos: int, novos: int, movimentacoes_novas: int, notificadas: int, alteracoes_notificadas: int, lacunas: list<string>}
     */
    public function gravar(
        FonteProcessual $fonte,
        array $raw,
        int $userId,
        ?int $participanteId = null,
        ?int $clienteId = null,
        ?string $numeroConsultado = null,
    ): array {
        $registros = $fonte->registrosDe($raw);

        $resumo = [
            'processos' => 0, 'novos' => 0, 'movimentacoes_novas' => 0,
            // Atos ANTIGOS que a janela mais funda trouxe e que não viram alerta. Contados à
            // parte de `movimentacoes_novas` de propósito: somá-los diria "50 novidades" num
            // processo parado há anos. Ver `$maisAntigaConhecida` em `gravarUm()`.
            'movimentacoes_historicas' => 0,
            'notificadas' => 0, 'alteracoes_notificadas' => 0, 'lacunas' => [],
        ];

        foreach ($registros as $registro) {
            if (! is_array($registro)) {
                continue;
            }

            $numero = Processo::normalizarNumero($registro[$fonte->chaveNumeroNoRegistro()] ?? null);

            if ($numero === '') {
                $numero = $numeroConsultado !== null ? Processo::normalizarNumero($numeroConsultado) : '';
            }

            if ($numero === '') {
                continue;
            }

            $r = DB::transaction(fn () => $this->gravarUm($fonte, $registro, $numero, $userId, $participanteId, $clienteId));

            $resumo['processos']++;
            $resumo['novos'] += $r['novo'] ? 1 : 0;
            $resumo['movimentacoes_novas'] += $r['movimentacoes_novas'];
            $resumo['movimentacoes_historicas'] += $r['movimentacoes_historicas'];

            if ($r['lacuna']) {
                $resumo['lacunas'][] = $numero;
            }

            // LINHA DE BASE é não haver movimentação conhecida — não "o processo ser novo".
            // A distinção importa: no monitoramento por número o usuário cadastra o processo
            // primeiro e a varredura traz as movimentações depois, então o processo já existe na
            // primeira captura. Amarrar em `$novo` faria cada processo cadastrado à mão despejar
            // 5 alertas — e a primeira varredura da Vivo, 1.000.
            if ($r['linha_de_base']) {
                $this->silenciar($r['processo']);

                continue;
            }

            // ═══ GATE DE COBERTURA ═══
            //
            // **Só processo COM ASSINATURA gera aviso.** Uma resposta desta chamada traz até 25
            // processos da parte, e só os assinados foram comprados — os outros vieram de carona.
            // Sem este gate, avisar era automático para todos eles, em três caminhos distintos:
            //
            //  - varredura do monitoramento agrupada por documento (`VarreduraProcessos`): 1
            //    processo pago arrastava os irmãos da mesma parte no mesmo tribunal;
            //  - vigilância da PARTE (`VigilanciaPartes`), que é assinatura de DESCOBERTA — ela
            //    promete "apareceu processo novo contra você", nunca acompanhamento de andamento;
            //  - consulta avulsa à la carte (`ProcessarConsultaJob`), em que o usuário só pediu
            //    para ver o acervo e passava a receber e-mail dele para sempre.
            //
            // Caso real que abriu isto: o processo 1044270-58.2025.8.26.0506 (`monitorado = false`,
            // sem `cobrado_ate`) mandou "Dados do processo mudaram" na varredura das 6h porque um
            // IRMÃO do mesmo cliente estava monitorado.
            //
            // O dado continua sendo gravado e continua aparecendo na tela: já foi pago nesta
            // resposta, e jogá-lo fora seria pior. O que o gate corta é o AVISO ATIVO — a única
            // coisa que a assinatura vende.
            if (! $r['processo']->monitorado) {
                $this->silenciar($r['processo']);

                continue;
            }

            // Notificação SEMPRE depois do commit da transação e em try/catch próprio: sob
            // RefreshDatabase o `afterCommit` não dispara, e falha de alerta não pode desfazer
            // uma captura já paga (memory project-emails-transacionais).
            if ($r['movimentacoes_novas'] > 0) {
                try {
                    $resumo['notificadas'] += $this->notificador->notificarProcesso($r['processo']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            // Alteração cadastral é aviso PRÓPRIO, não anexo do de movimentação: o e-SAJ costuma
            // redistribuir sem publicar movimento correspondente, então amarrar um ao outro faria
            // a mudança de vara passar em silêncio justamente no caso em que ela é a única
            // notícia do dia.
            if ($r['alteracoes'] > 0) {
                try {
                    $resumo['alteracoes_notificadas'] += $this->notificadorAlteracoes
                        ->notificarProcesso($r['processo']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $resumo;
    }

    /**
     * Tira da fila de aviso tudo que este processo tem pendente, sem emitir nada.
     *
     * Dois motivos para drenar em vez de simplesmente não notificar:
     *
     *  - **a fila não pode crescer para sempre.** Pendência é reavaliada em toda captura; um
     *    processo lido de carona há meses acumularia centenas de linhas `notificada_em IS NULL`
     *    para nada.
     *  - **assinar depois não pode despejar o passado.** Sem o dreno, o dia em que o usuário liga
     *    o monitoramento a primeira varredura encontraria todo o histórico pendente e mandaria
     *    dezenas de alertas de fatos velhos — é o mesmo despejo que a `linha_de_base` evita.
     *
     * A tela NÃO depende disto para destacar novidade: o realce e o contador da listagem comparam
     * `detectada_em` com `processos.visto_em` (leitura do usuário), não com `notificada_em`
     * (aviso do robô). Drenar apaga o e-mail, nunca o destaque.
     */
    private function silenciar(Processo $processo): void
    {
        $processo->movimentacoes()->whereNull('notificada_em')
            ->update(['notificada_em' => now()]);

        // Alteração cadastral entra no mesmo dreno. Fora daqui ela ficava pendente para sempre no
        // processo cuja captura caiu na linha de base — e reapareceria como aviso na primeira
        // captura que TIVESSE movimentação conhecida, meses depois do ato.
        $processo->alteracoes()->whereNull('notificada_em')
            ->update(['notificada_em' => now()]);
    }

    /**
     * @param  array<string,mixed>  $registro
     * @return array{novo: bool, movimentacoes_novas: int, alteracoes: int, lacuna: bool, linha_de_base: bool, processo: Processo}
     */
    private function gravarUm(
        FonteProcessual $fonte,
        array $registro,
        string $numero,
        int $userId,
        ?int $participanteId,
        ?int $clienteId,
    ): array {
        // 🔴 `comArquivados()` é OBRIGATÓRIO aqui. O scope global esconde o processo dormente, e
        // sem ele o `firstOrNew` não acharia a linha existente: tentaria INSERT e bateria na
        // unique `(user_id, numero_cnj)`. O sintoma seria a varredura estourando em processo que
        // o usuário nem vê.
        $processo = Processo::comArquivados()->firstOrNew(['user_id' => $userId, 'numero_cnj' => $numero]);
        $novo = ! $processo->exists;

        // Reencontrado por uma busca viva = deixou de ser dormente. Arquivar é dormência, não
        // lápide: se a origem devolve o processo para um alvo que o usuário consultou agora, ele
        // volta ao acervo com a linha do tempo que já tinha — que é o motivo inteiro de não
        // apagá-lo quando o cadastro dono foi excluído.
        $processo->arquivado_em = null;

        // Movimentações conhecidas ANTES de gravar as novas — é a âncora do diff e da lacuna.
        $conhecidos = $novo
            ? []
            : ProcessoMovimentacao::where('processo_id', $processo->id)->pluck('hash')->all();
        $ultimaConhecida = $novo
            ? null
            : ProcessoMovimentacao::where('processo_id', $processo->id)->max('data');

        // 🔴 A data MAIS ANTIGA já conhecida — a fronteira do backfill histórico.
        //
        // Existe por causa da troca de origem de 2026-09-01: o endpoint PAGO tem teto de 5
        // movimentações, o portal público entrega o processo INTEIRO (105 no primeiro medido). Num
        // processo que já era monitorado, a primeira varredura pela origem nova traz dezenas de
        // atos de ANOS atrás — todos inéditos para o nosso banco, todos "novos" pelo hash.
        //
        // Sem esta âncora, o `NotificadorMovimentacoes` dispararia um alerta para cada ato antigo
        // não-ruído (≈53% do corpus): o cliente receberia dezenas de avisos sobre despachos de
        // 2015 como se tivessem acabado de acontecer. Num produto de PRAZO, é o pior tipo de ruído
        // — ensina o usuário a ignorar o alerta que um dia vai importar.
        $maisAntigaConhecida = $novo
            ? null
            : ProcessoMovimentacao::where('processo_id', $processo->id)->min('data');

        $processo->fill($fonte->dadosProcessoDe($registro));
        $processo->numero_formatado = Processo::formatarNumero($numero);
        $processo->tribunal = Processo::tribunalDoNumero($numero);
        $processo->fonte_chave = method_exists($fonte, 'chave') ? $fonte->chave() : null;
        $processo->ultima_vez_visto_em = now();
        $processo->ultima_verificacao_em = now();

        if ($novo) {
            $processo->primeira_vez_em = now();
        }

        // Vínculo com a parte: só PREENCHE, nunca sobrescreve. O mesmo processo pode ser
        // alcançado por consultas de alvos diferentes (o participante de um lado, o cliente do
        // outro), e a primeira associação conhecida é a que vale — trocar em silêncio moveria o
        // processo de dono na tela do usuário.
        $processo->participante_id ??= $participanteId;
        $processo->cliente_id ??= $clienteId;

        // Diff cadastral ANTES do save — depois do UPDATE o valor antigo não existe mais em lugar
        // nenhum. É o que permite a linha do tempo mostrar "mudou de vara" / "valor retificado",
        // fato processual que o e-SAJ costuma NÃO publicar como movimentação.
        $alteracoes = $novo ? [] : $this->diffCadastral($processo);

        // `area` e as numerações alternativas são promovidas de `extras` para coluna: a primeira
        // porque é filtro do acervo, as segundas porque são BUSCA — e buscar dentro de jsonb com
        // LIKE por linha é caro e não indexa. O dado já vinha na resposta paga; só não era usado.
        $processo->area = $this->texto($processo->extras['area'] ?? null);

        $numeros = $this->vinculos->numerosAlternativos($processo);
        $processo->numeros_alternativos = $numeros['lista'] ?: null;
        $processo->numeros_busca = $numeros['busca'];

        $processo->save();

        foreach ($alteracoes as $alteracao) {
            ProcessoAlteracao::create($alteracao + [
                'processo_id' => $processo->id,
                'detectada_em' => now(),
            ]);
        }

        // Apensos: monitorar o principal e não o apenso é cobertura falsa, e a fonte já contou o
        // vínculo de graça nesta mesma resposta.
        $this->vinculos->sincronizar($processo);

        $movimentacoes = $fonte->movimentacoesDe($registro);
        $novas = 0;
        // Atos antigos absorvidos em silêncio nesta captura (ver `$maisAntigaConhecida`).
        $historicas = 0;

        foreach ($movimentacoes as $mov) {
            $hash = ProcessoMovimentacao::hashDe($mov['data'], $mov['texto']);

            if (in_array($hash, $conhecidos, true)) {
                continue;
            }

            $sinais = $this->classificador->classificar($mov['texto'], $mov['data']);

            // firstOrCreate e não create: a paginação instável do e-SAJ devolve o mesmo processo
            // duas vezes na MESMA varredura (medido: 5 dos 25 da página 2 também vieram na
            // página 1), então a colisão acontece dentro de uma execução só.
            // Ato ANTERIOR ao mais antigo que já conhecíamos não pode ser novidade: ele já
            // existia quando começamos a olhar, e só aparece agora porque a janela da origem
            // ficou mais funda. Nasce com `notificada_em` preenchida — entra na timeline (que é
            // o ganho da origem nova) sem virar alerta.
            // A primeira captura de movimentações pode chegar muito depois do cadastro.
            $backfill = $conhecidos === []
                || ($maisAntigaConhecida !== null && $mov['data'] < $maisAntigaConhecida);

            $criada = ProcessoMovimentacao::firstOrCreate(
                ['processo_id' => $processo->id, 'data' => $mov['data'], 'hash' => $hash],
                [
                    'texto' => $mov['texto'],
                    'teor' => $mov['teor'] ?? null,
                    'historica' => $backfill,
                    'tier' => $sinais['tier'],
                    'rotulo' => $sinais['rotulo'],
                    'prazo_inicio_em' => $sinais['prazo_inicio_em'],
                    'detectada_em' => now(),
                    'notificada_em' => $backfill ? now() : null,
                ],
            );

            // Teor que chega DEPOIS enriquece a linha existente, em vez de criar outra.
            //
            // 🔴 É o ponto inteiro de o teor morar fora do hash: a busca do documento no eproc é
            // uma requisição separada e pode falhar (ou estar sob o teto de documentos por
            // consulta). Sem este ramo, o ato ficaria para sempre com o teor da primeira captura
            // — inclusive quando essa captura foi a que falhou.
            if (! $criada->wasRecentlyCreated && ($mov['teor'] ?? null) !== null && $criada->teor === null) {
                $criada->forceFill(['teor' => $mov['teor']])->save();
            }

            if ($criada->wasRecentlyCreated) {
                // Backfill não conta como movimentação NOVA: o número alimenta o alerta, o resumo
                // e a decisão de lacuna, e contá-lo diria "50 novidades" num processo parado.
                $backfill ? $historicas++ : $novas++;
            }
        }

        // Lacuna: TODAS as movimentações da janela são inéditas e havia histórico antes. Sem
        // nenhuma âncora em comum, não dá para provar continuidade — pode ter caído uma 6ª pela
        // janela de 5. Diff PARCIAL (1 a 4 novas) prova continuidade e não é lacuna.
        // ⚠️ A conta compara com o que a janela DESTA captura trouxe de novo, descontando o
        // backfill: com a origem que devolve o processo inteiro, `count($movimentacoes)` são 105 e
        // `$novas` nunca as igualaria, então a lacuna deixaria de ser detectada em silêncio — o
        // oposto do bug, e igualmente ruim.
        $daJanela = count($movimentacoes) - $historicas;

        $lacuna = ! $novo
            && $daJanela > 0
            && $novas === $daJanela
            && $conhecidos !== [];

        if ($lacuna) {
            // Só as da janela: a mais antiga do BACKFILL é de anos atrás e faria a lacuna
            // declarar um buraco que nunca existiu.
            $daJanelaDatas = array_filter(
                array_column($movimentacoes, 'data'),
                fn (string $data) => $maisAntigaConhecida === null || $data >= $maisAntigaConhecida,
            );
            $maisAntigaNova = $daJanelaDatas === [] ? $ultimaConhecida : min($daJanelaDatas);

            $processo->forceFill([
                'possivel_lacuna' => true,
                // Buraco datável: entre o que já se conhecia e o mais antigo que chegou agora.
                'lacuna_de' => $ultimaConhecida,
                'lacuna_ate' => $maisAntigaNova,
            ])->save();
        } elseif ($processo->possivel_lacuna && $novas > 0 && $novas < count($movimentacoes)) {
            // Diff PARCIAL numa varredura seguinte prova continuidade — há movimentação em comum
            // com o que já se conhecia, logo nada caiu pela janela desta vez. Sem este ramo a flag
            // era write-once: o processo ficava presa a varredura diária para sempre (ignorando o
            // período que o cliente escolheu e pagou) e todo alerta futuro repetia as MESMAS datas
            // de um buraco havia muito fechado.
            $processo->forceFill([
                'possivel_lacuna' => false,
                'lacuna_de' => null,
                'lacuna_ate' => null,
            ])->save();
        }

        return [
            'novo' => $novo,
            'movimentacoes_novas' => $novas,
            // Atos antigos que a janela mais funda trouxe e que NÃO viram alerta. Sai no retorno
            // para a varredura poder registrar o enriquecimento sem confundi-lo com novidade.
            'movimentacoes_historicas' => $historicas,
            'alteracoes' => count($alteracoes),
            'lacuna' => $lacuna,
            // Nada conhecido antes desta captura ⇒ o que chegou é histórico, não novidade.
            'linha_de_base' => $conhecidos === [],
            'processo' => $processo,
        ];
    }

    /**
     * Campos cadastrais que mudaram nesta captura, prontos para virar linha da trilha.
     *
     * Três coisas NÃO são alteração e ficam de fora de propósito:
     *  - **dirty espúrio** — `decimal:2` devolve string e a ordem das chaves do jsonb varia, então
     *    o `getDirty()` acusa mudança onde o valor é o mesmo; a comparação é feita normalizada.
     *  - **null → valor** — é a ficha sendo completada (campo que a fonte não trazia antes), não
     *    um ato do tribunal. Anunciar "Juiz mudou de — para Fulano" seria mentira.
     *  - **valor → null** — a fonte omitiu o campo nesta varredura. Omissão não prova remoção, e
     *    a paginação instável do e-SAJ já provou que ausência ≠ inexistência.
     *
     * @return list<array{campo: string, de: string, para: string}>
     */
    private function diffCadastral(Processo $processo): array
    {
        $mudancas = [];
        $sujos = $processo->getDirty();

        foreach (array_keys(ProcessoAlteracao::ROTULOS) as $campo) {
            if (! array_key_exists($campo, $sujos)) {
                continue;
            }

            $de = $this->valorComparavel($campo, $processo->getOriginal($campo));
            $para = $this->valorComparavel($campo, $processo->getAttribute($campo));

            if ($de === null || $para === null || $de === $para) {
                continue;
            }

            $mudancas[] = ['campo' => $campo, 'de' => $de, 'para' => $para];
        }

        return $mudancas;
    }

    /** Texto limpo ou null. `-` é o "vazio" do e-SAJ e não é conteúdo. */
    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return ($texto === '' || $texto === '-') ? null : $texto;
    }

    /**
     * Um polo em texto comparável, seja ele string ou estrutura.
     *
     * O e-SAJ manda o polo como TEXTO (`autor: "Fulano"`); o PJe da Justiça do Trabalho manda uma
     * LISTA de objetos (`polo_ativo: [{nome, tipo, representantes[]}]`). Antes daqui o diff fazia
     * `(string) $v` no valor cru e estourava `Array to string conversion` na primeira varredura de
     * um processo trabalhista — erro que aborta a gravação inteira, não só o diff.
     *
     * Só o `nome` entra na comparação: `tipo` e `representantes` mudam com o andamento (troca de
     * advogado é rotina) e virariam alerta de "mudança de parte", que é o alerta mais alarmante
     * que o produto emite.
     */
    private function poloEmTexto(mixed $polo): string
    {
        if (is_array($polo)) {
            $nomes = [];

            foreach ($polo as $parte) {
                $nome = is_array($parte) ? ($parte['nome'] ?? null) : $parte;
                $nome = preg_replace('/\s+/u', ' ', trim((string) ($nome ?? '')));

                if ($nome !== '') {
                    $nomes[] = $nome;
                }
            }

            sort($nomes);

            return implode(', ', array_unique($nomes));
        }

        // Mesma regra do ramo acima, que só valia para o PJe: **advogado fora da comparação**.
        //
        // O e-SAJ manda nome da parte e advogados grudados numa string só, e ela caía aqui inteira
        // — então substabelecimento e renúncia (rotina) viravam "Dados do processo mudaram", o
        // alerta que o produto reserva para mudança de PARTE. Caso real: o processo
        // 1044270-58.2025.8.26.0506 gerou digest porque um dos três advogados do polo ativo saiu.
        return (string) $this->polos->semAdvogados((string) $polo);
    }

    /** Forma canônica do valor de um campo para comparar e exibir. Vazio vira null. */
    private function valorComparavel(string $campo, mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        if ($campo === 'polos') {
            // O jsonb chega ora como array (atributo já convertido), ora como string (original do
            // banco). Ordenar as chaves impede que reordenação do provedor vire "mudança".
            $polos = is_array($valor) ? $valor : json_decode((string) $valor, true);
            // `json_decode` de um escalar devolve escalar (`"Fulano"` → string), e `ksort` sobre
            // não-array é TypeError no PHP 8 — que subiria pelo `diffCadastral`, dentro da
            // transação, e faria a captura inteira ser revertida. Chamada paga descartada por um
            // dado malformado que nem é a regra.
            $polos = is_array($polos) ? $polos : [];
            ksort($polos);

            $partes = [];
            foreach ($polos as $chave => $polo) {
                $texto = $this->poloEmTexto($polo);

                if ($texto !== '') {
                    $partes[] = $chave.': '.$texto;
                }
            }

            return $partes === [] ? null : implode(' · ', $partes);
        }

        if ($campo === 'valor_acao') {
            return is_numeric($valor) ? number_format((float) $valor, 2, '.', '') : null;
        }

        $texto = preg_replace('/\s+/u', ' ', trim((string) $valor));

        return $texto === '' ? null : $texto;
    }
}
