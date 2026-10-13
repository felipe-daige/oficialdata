<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Rfb\NomeCanonico;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** R3: escolha explícita de identidade; patrimônio em pedido/PDF separado, sem cartório. */
class AprofundamentoSocios
{
    public function __construct(private DescobrirAlvoRelatorio $descoberta, private RelatorioPedidoService $pedidos) {}

    public function listar(RelatorioPedido $origem, User $owner): array
    {
        $this->validarOrigem($origem, $owner);

        return ['socios' => $this->socios($origem), 'busca' => $this->descoberta->opcoes($owner)['PF'],
            'anexos' => RelatorioPedido::where('user_id', $owner->id)
                ->where('composicao->socio_anexo->pedido_origem_id', $origem->id)->orderBy('id')->get()
                ->map(fn ($p) => $this->pedidos->paraTela($p))->all()];
    }

    public function socios(RelatorioPedido $origem): array
    {
        $dados = GerarRelatorioJob::dadosDosLotes($origem->lotesDa('identificacao'));
        $socios = [];
        foreach ((array) ($dados['qsa'] ?? []) as $socio) {
            $nome = trim((string) ($socio['nome'] ?? ''));
            $documento = (string) ($socio['cpf_cnpj'] ?? '');
            $mascara = ParticipacaoSocietaria::normalizarMascara($documento);
            $cpf = Cpf::valido($documento) ? Cpf::digitos($documento) : null;
            if ($nome === '' || in_array($socio['tipo'] ?? null, ['PJ', 'estrangeiro'], true)
                || (($socio['tipo'] ?? null) !== 'PF' && $mascara === null && $cpf === null)) {
                continue;
            }
            $chave = hash('sha256', NomeCanonico::normalizar($nome).'|'.$documento);
            $socios[$chave] = ['chave' => $chave, 'nome' => $nome, 'mascara' => $mascara,
                'cpf_publicado' => $cpf, 'qualificacao' => $socio['qualificacao'] ?? null];
        }

        return array_values($socios);
    }

    public function buscar(RelatorioPedido $origem, User $owner, User $ator, array $dados): array
    {
        $this->validarOrigem($origem, $owner);
        $socio = $this->socio($origem, $dados['socio']);
        $token = hash('sha256', implode('|', [$owner->id, $ator->id, $origem->id, $socio['chave'], $dados['idempotencia']]));
        $chave = 'relatorio:socio:'.$token;
        $impressao = hash('sha256', json_encode([trim($dados['finalidade']), (float) $dados['preco_confirmado']]));
        $anterior = Cache::get($chave);
        if (is_array($anterior)) {
            if (($anterior['impressao'] ?? null) !== $impressao) {
                $this->falhar('A solicitação já foi usada com outra finalidade ou preço.');
            }

            return $anterior['resultado'];
        }
        if ($socio['cpf_publicado'] !== null) {
            if ((float) $dados['preco_confirmado'] !== 0.0) {
                $this->falhar('O CPF já consta no cadastro. Não há cobrança de identificação.');
            }
            $resultado = ['success' => true, 'preco' => 0, 'candidatos' => [
                ['documento' => $socio['cpf_publicado'], 'documento_formatado' => Cpf::formatar($socio['cpf_publicado']),
                    'nome' => $socio['nome'], 'nascimento' => null, 'origem' => 'Cadastro societário'],
            ]];
        } else {
            $resultado = $this->descoberta->executar($owner, $ator, [
                'tipo_pessoa' => 'PF', 'nome' => $socio['nome'], 'finalidade' => $dados['finalidade'],
                'preco_confirmado' => $dados['preco_confirmado'], 'idempotencia' => $dados['idempotencia'],
            ], 'relatorio-socio-'.$origem->id.'-'.$socio['chave']);
            if (! ($resultado['success'] ?? false)) {
                return $resultado;
            }
        }
        $resultado['candidatos'] = array_values(array_filter($resultado['candidatos'], fn ($c) => Cpf::valido($c['documento'])
            && NomeCanonico::normalizar($c['nome']) === NomeCanonico::normalizar($socio['nome'])
            && ($socio['mascara'] === null || ParticipacaoSocietaria::mascara($c['documento']) === $socio['mascara'])));
        $resultado['token_selecao'] = $token;
        $resultado['confirmacao_obrigatoria'] = true;
        Cache::put($chave, ['owner' => $owner->id, 'ator' => $ator->id, 'origem' => $origem->id, 'socio' => $socio,
            'finalidade' => trim($dados['finalidade']), 'impressao' => $impressao, 'resultado' => $resultado], now()->addDay());

        return $resultado;
    }

    public function orcar(RelatorioPedido $origem, User $owner, User $ator, array $dados): array
    {
        $this->selecao($origem, $owner, $ator, $dados);
        $preco = $this->pedidos->precificar($owner, 'PF', [], tipo: 'bens');

        return ['preco' => $preco, 'preco_label' => 'R$ '.number_format($preco['total'], 2, ',', '.'),
            'cobertura' => 'Patrimônio e participações societárias. Sem pesquisa em cartórios.'];
    }

    public function contratar(RelatorioPedido $origem, User $owner, User $ator, array $dados): RelatorioPedido
    {
        return DB::transaction(function () use ($origem, $owner, $ator, $dados) {
            User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            [$selecao, $candidato] = $this->selecao($origem, $owner, $ator, $dados);
            $existente = RelatorioPedido::where('user_id', $owner->id)->where('documento', $candidato['documento'])
                ->where('composicao->socio_anexo->pedido_origem_id', $origem->id)->first();
            if ($existente !== null) {
                return $existente;
            }
            $orcamento = $this->orcar($origem, $owner, $ator, $dados);
            if (abs((float) $dados['preco_confirmado'] - $orcamento['preco']['total']) > 0.001) {
                $this->falhar('O preço mudou. Confira o novo orçamento antes de confirmar.');
            }
            if (RelatorioPedido::where('user_id', $owner->id)->where('documento', $candidato['documento'])
                ->where('tipo', 'bens')->whereIn('status', RelatorioPedido::ABERTOS)->exists()) {
                $this->falhar('Já existe uma Busca de bens deste CPF em andamento. Aguarde a conclusão.');
            }

            return $this->pedidos->abrir($owner, $ator, [
                'tipo' => 'bens', 'tipo_pessoa' => 'PF', 'documento' => $candidato['documento'],
                'nome' => $candidato['nome'], 'ufs' => [], 'finalidade' => $selecao['finalidade'],
                'socio_anexo' => ['pedido_origem_id' => $origem->id, 'empresa_documento' => $origem->documento,
                    'empresa_nome' => $origem->dados_identificacao['nome'] ?? $origem->nome_informado,
                    'nome' => $selecao['socio']['nome'], 'mascara' => $selecao['socio']['mascara'],
                    'nascimento_sugerido' => $candidato['nascimento'] ?? null,
                    'identidade_declarada_por' => $ator->id, 'identidade_declarada_em' => now()->toIso8601String(),
                    'origem_identificacao' => $candidato['origem'] ?? 'Base privada · identificação sugerida'],
            ]);
        });
    }

    private function selecao(RelatorioPedido $origem, User $owner, User $ator, array $dados): array
    {
        $this->validarOrigem($origem, $owner);
        $selecao = Cache::get('relatorio:socio:'.$dados['token_selecao']);
        if (! is_array($selecao) || $selecao['owner'] !== $owner->id || $selecao['ator'] !== $ator->id || $selecao['origem'] !== $origem->id) {
            $this->falhar('A identificação expirou ou não pertence a este pedido. Reabra a busca do sócio.');
        }
        $this->socio($origem, $selecao['socio']['chave']);
        $cpf = Cpf::digitos($dados['documento']);
        $candidato = collect($selecao['resultado']['candidatos'])->firstWhere('documento', $cpf);
        if ($candidato === null || ! filter_var($dados['identidade_confirmada'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $this->falhar('Escolha um CPF apresentado e confirme que ele pertence ao sócio.');
        }

        return [$selecao, $candidato];
    }

    private function socio(RelatorioPedido $origem, string $chave): array
    {
        $socio = collect($this->socios($origem))->firstWhere('chave', $chave);
        if ($socio === null) {
            $this->falhar('Sócio não encontrado no cadastro deste relatório.');
        }

        return $socio;
    }

    private function validarOrigem(RelatorioPedido $origem, User $owner): void
    {
        if ($origem->user_id !== $owner->id || $origem->tipo !== 'bens' || $origem->tipo_pessoa !== 'PJ'
            || $origem->status !== RelatorioPedido::STATUS_PRONTO || data_get($origem->composicao, 'socio_anexo') !== null) {
            $this->falhar('O aprofundamento exige uma Busca de bens de empresa concluída e pertencente à conta.');
        }
    }

    private function falhar(string $mensagem): never
    {
        throw ValidationException::withMessages(['socio' => $mensagem]);
    }
}
