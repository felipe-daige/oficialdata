<?php

namespace App\Services\Consultas;

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Cnpj;
use App\Support\Consultas\FichaAlvoDescoberto;
use App\Support\Consultas\PayloadSolicitanteTelefone;
use App\Support\Cpf;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** O telefone identifica seu próprio alvo. Executado depois do settlement, sem nova consulta. */
class ConcluirTelefoneDireto
{
    public function __construct(private EntitlementService $entitlements) {}

    public function execute(int $loteId): void
    {
        try {
            DB::transaction(function () use ($loteId) {
                $lote = ConsultaLote::lockForUpdate()->find($loteId);
                if (! $lote || ! ($lote->resultado_resumo['telefone_direto'] ?? false)
                    || $lote->origem === ConsultaLote::ORIGEM_API || $lote->fontes_selecionadas !== ['titular_telefone']) {
                    return;
                }
                $resultado = ConsultaResultado::where('consulta_lote_id', $loteId)->lockForUpdate()->first();
                if (! $resultado || $resultado->status !== ConsultaResultado::STATUS_SUCESSO) {
                    return;
                }
                $dados = (array) $resultado->resultado_dados;
                $bloco = (array) ($dados['titular_telefone'] ?? []);
                $doc = Documento::normalizar((string) ($bloco['titular_documento'] ?? ''));
                $tipo = strlen((string) $doc) === 11 && Cpf::valido((string) $doc) ? 'PF'
                    : (strlen((string) $doc) === 14 && Cnpj::valido((string) $doc) ? 'PJ' : null);
                $nome = mb_substr(trim((string) ($bloco['titular_nome'] ?? '')), 0, 200);
                $finalidade = trim((string) $lote->sensivel_finalidade);
                if (! $tipo || $nome === '' || mb_strlen($finalidade) < (int) config('advocacia.sensivel.finalidade_min', 10)) {
                    $this->registrarPendencia($resultado, $dados, 'A base não devolveu CPF/CNPJ válido e nome suficientes para cadastrar o titular.');

                    return;
                }
                // Serializa cadastro concorrente por conta; índice único por documento continua valendo.
                $owner = User::whereKey($lote->user_id)->lockForUpdate()->firstOrFail();
                $cliente = Cliente::where('user_id', $owner->id)->whereRaw(Documento::sqlChave('documento').' = ?', [$doc])->first();
                $novo = $cliente === null;
                if (! $cliente) {
                    $origem = FichaAlvoDescoberto::origemRef($tipo, $finalidade, extra: ['automatico' => true, 'resultado_id' => $resultado->id]);
                    $origem['fonte'] = 'titular_telefone';
                    $cliente = $this->entitlements->firstOrCreateClienteComCap($owner->id, $doc, [
                        'tipo_pessoa' => $tipo, 'nome' => $nome, 'razao_social' => $nome,
                        'origem_tipo' => 'MANUAL', 'origem_ref' => $origem, 'ativo' => true,
                    ]);
                }
                if (! $cliente) {
                    $this->registrarPendencia($resultado, $dados, 'Titular encontrado. O limite de clientes do plano impediu o cadastro automático; o resultado foi preservado.');

                    return;
                }
                $novo = $novo && $cliente->wasRecentlyCreated;
                if ($novo) {
                    FichaAlvoDescoberto::aplicarFicha($cliente, $dados, $doc, $resultado->id);
                } else {
                    // Completa apenas lacunas; não troca os dados que o usuário já mantém na ficha.
                    $ficha = DocumentosNomeados::ficha($dados, $doc);
                    foreach ($ficha['colunas'] ?? [] as $campo => $valor) {
                        if (blank($cliente->{$campo})) {
                            $cliente->{$campo} = $valor;
                        }
                    }
                    $cliente->save();
                }
                $dados['_solicitacao_telefone'] ??= $dados['_alvo_contexto'] ?? [];
                $dados['_alvo_contexto'] = array_filter([
                    'documento' => $doc, 'tipo_pessoa' => $tipo, 'nome' => $cliente->razao_social ?: $cliente->nome,
                    'telefone' => $bloco['telefone'] ?? ($dados['_alvo_contexto']['telefone'] ?? null),
                ]);
                // Depois do `aplicarFicha`, que lê o payload inteiro: o cadastro do solicitante sai
                // do nível de cima junto com a identidade que ele descrevia.
                $dados = PayloadSolicitanteTelefone::quarentenar($dados);
                $criadoAqui = $novo || (($dados['_titular_cliente']['status'] ?? '') === 'criado' && (int) ($dados['_titular_cliente']['id'] ?? 0) === $cliente->id);
                $dados['_titular_cliente'] = ['id' => $cliente->id, 'status' => $criadoAqui ? 'criado' : 'existente'];
                $dados['titular_telefone']['cadastro_titular'] = $criadoAqui ? 'Titular cadastrado automaticamente como cliente.' : 'Titular associado ao cliente já cadastrado.';
                $resultado->forceFill(['cliente_id' => $cliente->id, 'participante_id' => null,
                    'alvo_tipo' => 'cliente', 'alvo_documento' => $doc, 'resultado_dados' => $dados])->save();
            });
        } catch (\Throwable $e) {
            // Uma falha cadastral não desfaz o resultado já pago nem dispara outra chamada à origem.
            Log::warning('cadastro do titular do telefone falhou', ['lote_id' => $loteId, 'erro' => $e->getMessage()]);
        }
    }

    private function registrarPendencia(ConsultaResultado $resultado, array $dados, string $mensagem): void
    {
        $dados['titular_telefone']['cadastro_titular'] = $mensagem;
        $dados['_solicitacao_telefone'] ??= $dados['_alvo_contexto'] ?? [];
        $telefone = $dados['titular_telefone']['telefone'] ?? ($dados['_alvo_contexto']['telefone'] ?? '');
        $dados['_alvo_contexto'] = ['telefone' => $telefone, 'nome' => 'Telefone '.$telefone];
        // A linha fica SEM alvo — então o cadastro do solicitante aqui enganaria ainda mais: seria
        // uma situação cadastral sem ninguém a quem pertencer.
        $dados = PayloadSolicitanteTelefone::quarentenar($dados);
        // A referência provisória do motor não afirma que a linha pertence ao solicitante.
        $resultado->forceFill(['cliente_id' => null, 'participante_id' => null,
            'alvo_tipo' => null, 'alvo_documento' => null, 'resultado_dados' => $dados])->save();
    }
}
