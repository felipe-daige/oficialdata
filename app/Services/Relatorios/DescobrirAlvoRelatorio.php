<?php

namespace App\Services\Relatorios;

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CotaNaInvestigacao;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Provedores\MensalidadeProvedorService;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Services\SaldoService;
use App\Support\Documento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Descoberta deliberada antes da compra: não cria investigação nem consulta ao digitar. */
class DescobrirAlvoRelatorio
{
    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private FonteRegistry $fontes,
        private ProviderResolver $providers,
        private ParticipacaoSocietaria $rfb,
        private SaldoService $saldo,
        private MensalidadeProvedorService $mensalidades,
        private CotaNaInvestigacao $cota,
    ) {}

    public function opcoes(User $owner): array
    {
        $fonte = $this->fontes->get('busca_cpf_por_nome');
        $valor = round($this->catalogo->precoDe('busca_cpf_por_nome', [], $owner->id), 2);

        return [
            'PF' => [
                'disponivel' => $fonte?->pronta() && ! $this->fontes->indisponivel('busca_cpf_por_nome') && ! $this->mensalidades->bloqueado('skynet'),
            ] + $this->cota->oferta($owner, 'busca_cpf_por_nome', $valor),
            'PJ' => ['disponivel' => $this->rfb->disponivel(), 'preco' => 0],
        ];
    }

    /** A oferta da busca de CPF pelo nome, já com o catálogo liberado para a conta. */
    public function ofertaNome(User $owner, int $userId): array
    {
        $oferta = $this->opcoes($owner)['PF'];
        if ($oferta['disponivel'] && \App\Support\FonteSensivel::restrita('busca_cpf_por_nome')) {
            $grupos = $this->catalogo->gruposPorChave($userId, ['busca_cpf_por_nome']);
            $fonte = collect($grupos)->pluck('fontes')->flatten(1)->first();
            if (($fonte['estado'] ?? null) === 'restrita') {
                return \App\Support\FonteSensivel::ofertaRestrita($fonte['nome']) + ['disponivel' => false];
            }
        }
        $oferta['disponivel'] = $oferta['disponivel']
            && in_array('busca_cpf_por_nome', $this->catalogo->chavesDisponiveis(userId: $userId), true);

        return $oferta;
    }

    public function executar(User $owner, User $ator, array $dados, string $contexto = 'relatorios'): array
    {
        $nome = NomeCanonico::normalizar($dados['nome']);
        if (count(array_filter(explode(' ', $nome))) < 2) {
            $this->falhar('Informe o nome completo ou a razão social com pelo menos duas palavras.');
        }
        $tipo = $dados['tipo_pessoa'];
        if ($tipo === 'PF' && (! app(BuscaCpfPorNomeFonte::class)->aplicavelPara(['nome_busca' => $nome])
            || mb_strlen(trim($dados['finalidade'] ?? '')) < (int) config('advocacia.sensivel.finalidade_min', 10))) {
            $this->falhar('Informe um nome completo válido e descreva a finalidade da busca.');
        }
        $impressao = hash('sha256', json_encode([$tipo, $nome, trim($dados['finalidade'] ?? ''), (float) $dados['preco_confirmado']]));
        $chave = $contexto.':descoberta:'.hash('sha256', $owner->id.'|'.$ator->id.'|'.$dados['idempotencia']);
        // Trava por alvo também impede duas chaves diferentes em chamadas simultâneas.
        $lock = Cache::lock($contexto.':descoberta:lock:'.hash('sha256', $owner->id.'|'.$tipo.'|'.$nome), (int) config('telegram.skynet.timeout', 90) + 60);
        if (! $lock->get()) {
            $this->falhar('Uma busca para este nome está em andamento. Aguarde antes de tentar novamente.');
        }
        try {
            if ($anterior = Cache::get($chave)) {
                if ($anterior['impressao'] !== $impressao) {
                    $this->falhar('Esta solicitação já foi usada para outra busca. Inicie uma nova busca.');
                }
                if (isset($anterior['erro'])) {
                    return ['success' => false, 'error' => $anterior['erro'], 'tentativa_finalizada' => true];
                }
                if (! isset($anterior['resultado'])) {
                    $this->falhar('Esta busca ainda não tem resposta confirmada. Aguarde; não repita a cobrança.');
                }

                return $anterior['resultado'] + ['oferta' => $this->opcoes($owner)[$tipo]];
            }
            if ($tipo === 'PF' && ! \App\Support\FonteSensivel::liberadaPara($ator, 'busca_cpf_por_nome')) {
                $this->falhar('Consulta restrita. Fale com a nossa equipe para liberar na sua conta.');
            }
            $opcao = $this->opcoes($owner)[$tipo];
            if (! $opcao['disponivel']) {
                $this->falhar('A busca está pausada no momento. Você pode informar o CPF/CNPJ diretamente.');
            }
            $preco = (float) $opcao['preco'];
            if (abs($preco - (float) $dados['preco_confirmado']) > 0.001) {
                $this->falhar('O preço da busca mudou. Atualize a página para conferir antes de pagar.');
            }
            Cache::put($chave, ['impressao' => $impressao], now()->addDay());
            Log::info($contexto.'.descoberta.solicitada', ['owner_id' => $owner->id, 'ator_id' => $ator->id, 'tipo_pessoa' => $tipo, 'finalidade' => trim($dados['finalidade'] ?? ''), 'solicitacao' => hash('sha256', $chave), 'preco' => $preco]);
            $debitado = false;
            $reserva = null;
            // Onde a busca foi pedida, como o extrato mostra. A Clara (26/11/2026) caía em "Relatórios".
            $origem = match ($contexto) {
                'consultas' => 'Consultas',
                'assistente' => 'Clara',
                default => 'Relatórios',
            };
            try {
                if ($opcao['na_cota'] ?? false) {
                    $reserva = $this->cota->reservar($owner, 'busca_cpf_por_nome', 'nome:'.hash('sha256', $nome));
                    if ($reserva === null) {
                        // Outra consulta usou a última vaga. Nunca lançar um excedente sem confirmação.
                        throw new \RuntimeException('A disponibilidade da cota mudou.');
                    }
                } elseif ($preco > 0) {
                    $debitado = $this->saldo->deduct($owner, $preco, 'consulta_lote', $origem.' · busca de CPF por nome');
                    if (! $debitado) {
                        throw new \RuntimeException('Saldo insuficiente ou indisponível para esta busca. Recarregue o saldo.');
                    }
                }
                if ($tipo === 'PJ') {
                    $resposta = $this->rfb->buscarEmpresasPorRazaoSocial($nome);
                    if (! in_array($resposta['status'], ['encontrado', 'nada_consta'], true)) {
                        throw new \RuntimeException('Base RFB indisponível para esta busca.');
                    }
                    $candidatos = array_map(fn ($c) => [
                        'documento' => $c['cnpj'], 'documento_formatado' => Documento::formatar($c['cnpj']),
                        'nome' => $c['razao_social'], 'tipo_pessoa' => 'PJ', 'origem' => 'Base RFB',
                    ], $resposta['empresas']);
                    $total = count($candidatos);
                } else {
                    $fonte = app(BuscaCpfPorNomeFonte::class);
                    $resposta = $this->providers->resolver('skynet')->consultar($fonte->slug(), $fonte->params(['nome_busca' => $nome]));
                    if (! in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)) {
                        throw new \RuntimeException('A origem não concluiu a busca.');
                    }
                    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)['busca_cpf_por_nome'];
                    $candidatos = [];
                    foreach ($bloco['candidatos'] ?? [] as $c) {
                        if (NomeCanonico::normalizar($c['nome'] ?? '') !== $nome) {
                            continue;
                        }
                        $candidatos[] = [
                            'documento' => $c['cpf'], 'documento_formatado' => $c['cpf_formatado'],
                            'nome' => $c['nome'], 'nascimento' => $c['nascimento'], 'sexo' => $c['sexo'],
                            'tipo_pessoa' => 'PF', 'origem' => 'Base privada · identificação sugerida',
                        ];
                    }
                    $total = (int) ($bloco['total_origem'] ?? count($candidatos));
                }
                $resultado = ['success' => true, 'candidatos' => $candidatos, 'total_origem' => $total,
                    'preco' => $preco, 'na_cota' => $reserva !== null];
            } catch (Throwable $e) {
                if ($reserva !== null) {
                    $this->cota->estornar($reserva);
                }
                if ($debitado) {
                    $this->saldo->add($owner, $preco, 'consulta_refund', $origem.' · estorno da busca de CPF não concluída');
                }
                $erro = match (true) {
                    $debitado => 'A origem não concluiu a busca. O valor foi estornado.',
                    $reserva !== null => 'A origem não concluiu a busca. A unidade voltou para a cota.',
                    $opcao['na_cota'] ?? false => 'A cota mudou. Atualize a página para conferir o valor. Nada foi cobrado.',
                    $preco > 0 => 'Saldo insuficiente ou indisponível para esta busca. Recarregue o saldo.',
                    default => 'Não foi possível concluir a busca. Nada foi cobrado.',
                };
                Cache::put($chave, ['impressao' => $impressao, 'erro' => $erro], now()->addDay());

                return ['success' => false, 'error' => $erro, 'tentativa_finalizada' => true];
            }
            // Guardar a resposta paga antes de qualquer escrita derivada; reenvio não consulta nem cobra.
            Cache::put($chave, ['impressao' => $impressao, 'resultado' => $resultado], now()->addDay());
            Log::info($contexto.'.descoberta', [
                'owner_id' => $owner->id, 'ator_id' => $ator->id, 'tipo_pessoa' => $tipo,
                'finalidade' => trim($dados['finalidade'] ?? ''), 'solicitacao' => hash('sha256', $chave),
                'preco' => $preco, 'candidatos' => count($candidatos),
            ]);

            // A oferta seguinte é lida depois da reserva e também no reenvio idempotente.
            return $resultado + ['oferta' => $this->opcoes($owner)[$tipo]];
        } finally {
            $lock->release();
        }
    }

    private function falhar(string $mensagem): never
    {
        throw ValidationException::withMessages(['descoberta' => $mensagem]);
    }
}
