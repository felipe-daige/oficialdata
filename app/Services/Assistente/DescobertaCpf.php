<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Assistente\Exceptions\UsoRecusado;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Busca do CPF pelo nome DENTRO do chat (conversa 49, 26/11/2026: "não fez a consulta nem nada").
 *
 * Dois tempos, como a cesta: PREPARAR (ferramenta `descobrir_cpf`, R$ 0: confere nome e máscara
 * contra o que a pessoa escreveu e guarda o pedido atrás de um token que o modelo nunca recebe) e
 * CONFIRMAR (o clique humano, com a finalidade de LGPD).
 *
 * 🔴 Não há caminho de dinheiro aqui. O clique executa a MESMA descoberta paga da etapa de alvos de
 * `/app/consultas` (`DescobrirAlvoRelatorio`): preço, débito, estorno da origem que falhou,
 * idempotência e trilha são os de lá. O que este serviço acrescenta é do chat: o token, o teto
 * diário de gasto do `PoliticaUso` e o filtro dos homônimos pelos dígitos que a Receita publica.
 */
class DescobertaCpf
{
    public const TTL_MINUTOS = 30;

    private const FAIXA = 2;

    public function __construct(
        private DescobrirAlvoRelatorio $descoberta,
        private CatalogoFontesAvulsas $catalogo,
        private HistoricoConversa $historico,
    ) {}

    /** @param array{nome?: string, mascara?: string} $args */
    public function preparar(array $args, User $dono, AssistenteConversa $conversa, string $textoDaPessoa): array
    {
        $base = ['tipo' => 'descoberta_cpf', 'observacao' => 'Nada foi consultado nem cobrado.'];
        $mascaraDita = trim((string) ($args['mascara'] ?? ''));
        $mascara = null;
        // Conversa 51: CPF INTEIRO de quem queria achá-lo. A busca é a mesma, filtrada pelos dígitos do meio;
        // o CPF dito fica guardado para o resultado dizer se confere. Só vale o que a pessoa escreveu.
        $cpfInformado = CpfParcial::cpfsCompletos($mascaraDita)[0] ?? null;
        if ($cpfInformado !== null) {
            if (! in_array($cpfInformado, CpfParcial::cpfsCompletos($textoDaPessoa), true)) {
                return $base + ['estado' => 'erro', 'erro' => 'Este CPF não aparece no que a pessoa escreveu.',
                    'orientacao' => 'Use só o CPF que a pessoa escreveu, ou mascara "".'];
            }
            $mascara = ParticipacaoSocietaria::mascara($cpfInformado);
        } elseif ($mascaraDita !== '') {
            $mascara = CpfParcial::mascaras($mascaraDita)[0] ?? null;
            if ($mascara === null || ! in_array($mascara, CpfParcial::mascaras($textoDaPessoa), true)) {
                return $base + ['estado' => 'erro', 'erro' => 'Esta máscara não aparece no que a pessoa escreveu.',
                    'orientacao' => 'Use só a máscara que a pessoa escreveu, ou mascara "".'];
            }
        }
        $nome = CpfParcial::nomeEscrito((string) ($args['nome'] ?? ''), $textoDaPessoa);
        if ($nome === '') {
            return $base + ['estado' => 'falta_nome', ...($cpfInformado !== null ? ['cpf_informado' => $cpfInformado] : []), ...($mascara !== null ? ['mascara' => CpfParcial::formatada($mascara)] : []),
                'orientacao' => 'Falta o nome civil completo, escrito pela pessoa. Peça só isso, em uma frase.'];
        }
        $oferta = $this->descoberta->opcoes($dono)['PF'];
        if (! $oferta['disponivel'] || ! in_array('busca_cpf_por_nome', $this->catalogo->chavesDisponiveis(userId: $dono->id), true)) {
            return $base + ['estado' => 'indisponivel', 'nome' => $nome,
                'orientacao' => 'A busca do CPF pelo nome não está disponível para esta conta agora. Diga isso em uma frase; '
                    .'com o CPF inteiro, as outras consultas seguem possíveis.'];
        }

        $token = Str::random(48);
        Cache::put($this->chave($dono, $conversa, $token), ['nome' => $nome, 'mascara' => $mascara,
            'cpf_informado' => $cpfInformado, 'preco' => (float) $oferta['preco'], 'resultado' => null],
            now()->addMinutes(self::TTL_MINUTOS));

        return ['tipo' => 'descoberta_cpf', 'estado' => 'pronta', 'nome' => $nome,
            'mascara' => $mascara !== null ? CpfParcial::formatada($mascara) : null,
            ...($cpfInformado !== null ? ['cpf_informado' => $cpfInformado] : []), 'preco' => (float) $oferta['preco'],
            'cota' => $oferta['cota'] ?? null, 'na_cota' => $oferta['na_cota'] ?? false,
            'finalidade_min' => (int) config('advocacia.sensivel.finalidade_min', 10),
            'confirmacao' => $token, 'expira_em' => now()->addMinutes(self::TTL_MINUTOS)->toIso8601String(),
            'observacao' => 'Nada foi consultado nem cobrado ainda. A busca só sai com o seu clique em Confirmar.',
            'orientacao' => 'Cartão pronto, com o preço desta conta, o campo de finalidade e o botão Confirmar. Responda em UMA '
                .'frase: '.match (true) {
                    $cpfInformado !== null => 'o CPF veio inteiro, e a busca pelo nome confere se ele é desta pessoa e traz o '
                        .'nascimento; escrever a finalidade e confirmar, ou dizer o objetivo para seguir sem conferir. ',
                    $mascara !== null => 'a busca filtra os homônimos pelos dígitos do CPF parcial; escrever a finalidade e confirmar. ',
                    default => 'a busca lista as pessoas com este nome; escrever a finalidade e confirmar. ',
                }
                .'Não cite preço e NUNCA diga que buscou: só o clique da pessoa executa.'];
    }

    /**
     * O clique humano, sob trava. Replay devolve o resultado já obtido sem buscar de novo; recusa de
     * finalidade ou de teto não queima o pedido, que continua valendo até expirar.
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function confirmar(User $dono, User $ator, AssistenteConversa $conversa, string $token, string $finalidade): array
    {
        $chave = $this->chave($dono, $conversa, $token);

        return Cache::lock($chave.':lock', (int) config('telegram.skynet.timeout', 90) + 60)->block(3,
            function () use ($chave, $dono, $ator, $conversa, $token, $finalidade) {
                $p = Cache::get($chave);
                if (! is_array($p)) {
                    return [409, ['message' => 'Esta busca expirou. Peça de novo para buscar o CPF.']];
                }
                if ($p['resultado'] !== null) {
                    return [200, $p['resultado']];
                }
                $finalidade = trim($finalidade);
                if (mb_strlen($finalidade) < (int) config('advocacia.sensivel.finalidade_min', 10)) {
                    return [422, ['message' => 'Descreva a finalidade da busca (LGPD) com um pouco mais de detalhe.']];
                }
                $politica = app(PoliticaUso::class);
                if ($p['preco'] > 0) {
                    try {
                        $politica->autorizarGasto($dono, $p['preco'], self::FAIXA);
                    } catch (UsoRecusado $e) {
                        return [$e->getStatusCode(), ['message' => $e->getMessage()]];
                    }
                }

                try {
                    $r = $this->descoberta->executar($dono, $ator, ['nome' => $p['nome'], 'finalidade' => $finalidade,
                        'preco_confirmado' => $p['preco'], 'tipo_pessoa' => 'PF',
                        // Determinística por pedido: o mesmo clique nunca paga duas buscas.
                        'idempotencia' => 'clara-'.substr(hash('sha256', $token), 0, 40)], 'assistente');
                } catch (ValidationException $e) {
                    return [422, ['message' => (string) collect($e->errors())->flatten()->first()]];
                }
                if (! ($r['success'] ?? false)) {
                    return [422, ['message' => (string) ($r['error'] ?? 'Não foi possível concluir a busca.')]];
                }
                $cobrado = (float) ($r['preco'] ?? $p['preco']);
                if ($cobrado > 0) {
                    $politica->registrarGasto($dono, $cobrado, self::FAIXA);
                }

                $todos = array_values((array) ($r['candidatos'] ?? []));
                $batem = $p['mascara'] === null ? $todos : array_values(array_filter($todos,
                    fn (array $c) => ParticipacaoSocietaria::mascara((string) ($c['documento'] ?? '')) === $p['mascara']));
                // Conferência do CPF inteiro: confere quando ELE está entre os achados; um homônimo com os
                // mesmos dígitos do meio não confirma nada, mas fica no cartão (pode ser erro de digitação).
                $cpfInformado = $p['cpf_informado'] ?? null;
                $exatos = $cpfInformado === null ? [] : array_values(array_filter($batem,
                    fn (array $c) => Cpf::digitos((string) ($c['documento'] ?? '')) === Cpf::digitos($cpfInformado)));
                $resultado = ['tipo' => 'descoberta_cpf', 'estado' => 'concluida', 'nome' => $p['nome'],
                    'mascara' => $p['mascara'] !== null ? CpfParcial::formatada($p['mascara']) : null,
                    ...($cpfInformado !== null ? ['cpf_informado' => $cpfInformado, 'confere' => $exatos !== []] : []),
                    'candidatos' => array_map(fn (array $c) => array_intersect_key($c,
                        array_flip(['documento', 'documento_formatado', 'nome', 'nascimento', 'sexo'])), $exatos !== [] ? $exatos : $batem),
                    'total_homonimos' => count($todos), 'total_origem' => (int) ($r['total_origem'] ?? count($todos)),
                    'na_cota' => $r['na_cota'] ?? false, 'cota' => $r['oferta']['cota'] ?? null, 'cobrado' => $cobrado];
                $resultado['texto'] = self::texto($resultado);
                // O desfecho entra na conversa como fala da Clara: o cartão fica no histórico e o texto,
                // com o CPF achado, chega ao modelo no turno seguinte ("consulte os processos dela").
                $this->historico->registrarAssistente($conversa, $resultado['texto'],
                    [['ferramenta' => 'descobrir_cpf', 'resultado' => $resultado]]);
                $p['resultado'] = $resultado;
                Cache::put($chave, $p, now()->addMinutes(self::TTL_MINUTOS));
                Log::info('Assistente IA: busca de CPF confirmada', ['dono' => $dono->id, 'ator' => $ator->id,
                    'conversa' => $conversa->id, 'valor' => $cobrado, 'homonimos' => count($todos), 'batem' => count($batem),
                    'com_mascara' => $p['mascara'] !== null]);

                return [200, $resultado];
            });
    }

    /** O desfecho em uma ou duas frases, como a Clara o diria. */
    public static function texto(array $r): string
    {
        if (isset($r['cpf_informado'])) {
            return self::textoDaConferencia($r);
        }
        $mascara = $r['mascara'];
        $n = count($r['candidatos']);
        if ($n === 1) {
            $c = $r['candidatos'][0];
            $quem = trim(($c['nome'] ?? '').(filled($c['nascimento'] ?? null) ? ', nascimento em '.$c['nascimento'] : ''));

            return ($mascara !== null ? "O CPF que bate com {$mascara} é " : 'Achei um CPF para este nome: ')
                .$c['documento_formatado'].($quem !== '' ? " ({$quem})" : '').'. Posso seguir com as consultas deste CPF.';
        }
        if ($n > 1) {
            return ($mascara !== null ? "{$n} pessoas com este nome têm os dígitos {$mascara}" : "{$n} pessoas têm este nome")
                .'. Confira a data de nascimento no cartão e escolha com quem seguir.';
        }
        if ($r['total_homonimos'] > 0 && $mascara !== null) {
            return "A busca achou {$r['total_homonimos']} ".($r['total_homonimos'] === 1 ? 'pessoa' : 'pessoas')
                ." com este nome, mas nenhuma com os dígitos {$mascara}. Confira o nome civil e os dígitos.";
        }

        return 'A busca terminou sem nenhum CPF para este nome. Confira se o nome civil está completo e correto.';
    }

    /** Conferência do CPF inteiro: confere ou não, e o passo seguinte, que é o objetivo. */
    private static function textoDaConferencia(array $r): string
    {
        $cpf = $r['cpf_informado'];
        $quem = fn (array $c) => trim(($c['nome'] ?? '').(filled($c['nascimento'] ?? null) ? ', nascimento em '.$c['nascimento'] : ''));
        if ($r['confere'] ?? false) {
            $c = $r['candidatos'][0];

            return "Confere: o CPF {$cpf} é de ".$quem($c).'. Siga com este CPF e me diga o objetivo, para eu indicar a '
                .'consulta, o kit ou o relatório mais adequado.';
        }
        if ($r['candidatos'] !== []) {
            $outros = implode('; ', array_map(fn (array $c) => $c['documento_formatado'].' ('.$quem($c).')', $r['candidatos']));

            return "O CPF {$cpf} não confere com este nome. Com os mesmos dígitos do meio, a busca achou: {$outros}. "
                .'Confira no cartão com qual seguir.';
        }

        return "O CPF {$cpf} não confere com este nome: a busca achou {$r['total_homonimos']} "
            .($r['total_homonimos'] === 1 ? 'pessoa' : 'pessoas').' com o nome, nenhuma com este CPF. Confira o nome civil e o CPF.';
    }

    private function chave(User $dono, AssistenteConversa $conversa, string $token): string
    {
        return 'assistente:descoberta-cpf:'.$dono->id.':'.$conversa->id.':'.hash('sha256', $token);
    }
}
