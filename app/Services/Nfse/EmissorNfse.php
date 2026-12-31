<?php

namespace App\Services\Nfse;

use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\PrefixoReferencia;
use App\Support\Documento;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;

/**
 * NFS-e sob pedido, uma por pagamento Asaas aprovado (docs/produtos/admin/notas-fiscais.md).
 *
 * As notas moram no Asaas; o vínculo com o pagamento é o `externalReference` `pagamento:{id}`. A
 * nota nº 1, emitida à mão em 08/12/2026, usa `deposito:{id}` e vale igual na leitura.
 *
 * 🔴 O tomador pode ser outro documento que o do pagador (filial baixada, CPF do sócio): nesse caso a
 * nota vai para um cliente Asaas próprio, achado pelo documento ou criado sem avisos automáticos. O
 * cliente do pagamento nunca é alterado: é por ele que o checkout acha a conta na próxima cobrança.
 */
class EmissorNfse
{
    /** Situações que liberam emitir de novo para o mesmo pagamento. */
    private const INATIVAS = ['CANCELED', 'ERROR'];

    private const TETO_LEITURA = 500;

    public const TRIBUTOS_VENCIDOS = 'Os impostos da nota mudaram em 01/03/2027 e ainda não foram atualizados no sistema. Nenhuma nota foi enviada.';

    private AsaasClient $asaas;

    public function __construct(private AdminAcaoService $log, ?AsaasClient $asaas = null)
    {
        $this->asaas = $asaas ?? AsaasClient::recebimento();
    }

    public function referencia(MercadoPagoPayment $p): string
    {
        return 'pagamento:'.$p->id;
    }

    /**
     * Notas do Asaas, mais novas primeiro, até {@see TETO_LEITURA}.
     *
     * @return list<array<string, mixed>>
     */
    public function listarNotas(): array
    {
        $notas = [];
        for ($offset = 0; $offset < self::TETO_LEITURA; $offset += 100) {
            $pagina = $this->asaas->notas(['limit' => 100, 'offset' => $offset]);
            array_push($notas, ...array_values((array) ($pagina['data'] ?? [])));
            if (! ($pagina['hasMore'] ?? false)) {
                break;
            }
        }

        return $notas;
    }

    /**
     * Id do pagamento ⇒ nota que vale para ele (a ativa vence a cancelada).
     *
     * @param  list<array<string, mixed>>  $notas
     * @return array<int, array<string, mixed>>
     */
    public function indexarPorPagamento(array $notas): array
    {
        $porPagamento = [];
        foreach ($notas as $nota) {
            if (! preg_match('/^(?:pagamento|deposito):(\d+)$/', (string) ($nota['externalReference'] ?? ''), $m)) {
                continue;
            }
            $id = (int) $m[1];
            $atual = $porPagamento[$id] ?? null;
            if ($atual === null || ($this->inativa($atual) && ! $this->inativa($nota))) {
                $porPagamento[$id] = $nota;
            }
        }

        return $porPagamento;
    }

    /** @return array<string, mixed>|null a nota não cancelada do pagamento, se houver */
    public function notaAtiva(MercadoPagoPayment $p): ?array
    {
        foreach ([$this->referencia($p), 'deposito:'.$p->id] as $referencia) {
            // Confere a referência de novo aqui: se o Asaas ignorar o filtro (já ignora em outra
            // listagem), qualquer nota ativa bloquearia todos os pagamentos.
            $ativa = collect((array) ($this->asaas->notas(['externalReference' => $referencia, 'limit' => 100])['data'] ?? []))
                ->first(fn (array $n) => ($n['externalReference'] ?? null) === $referencia && ! $this->inativa($n));
            if ($ativa !== null) {
                return $ativa;
            }
        }

        return null;
    }

    /** @return array{customer_id: ?string, nome: ?string, documento: ?string, email: ?string} */
    public function tomadorDoPagamento(MercadoPagoPayment $p): array
    {
        // Depósito guarda `{cobranca: …}`; cobrança de assinatura guarda a cobrança direto no payload.
        $id = $p->payload['cobranca']['customer'] ?? $p->payload['customer'] ?? null;
        $cliente = is_string($id) && $id !== '' ? $this->asaas->cliente($id) : [];

        return [
            'customer_id' => $cliente['id'] ?? null,
            'nome' => $cliente['name'] ?? null,
            'documento' => Documento::normalizar($cliente['cpfCnpj'] ?? null) ?: null,
            'email' => $cliente['email'] ?? null,
        ];
    }

    /** A nota sairia com imposto que não vale mais? (`nfse.tributos_ate`, no dia de Brasília) */
    public function tributosVencidos(): bool
    {
        return now('America/Sao_Paulo')->toDateString() > (string) config('nfse.tributos_ate');
    }

    /**
     * Agenda e autoriza a nota do pagamento.
     *
     * @param  array{documento: string, nome: string, email?: ?string, endereco?: ?array<string, ?string>,
     *               valor: float, descricao: string, observacoes?: ?string}  $dados
     * @return array<string, mixed> a nota como o Asaas devolveu; `aviso` quando não deu para autorizar na hora
     *
     * @throws EmissaoRecusada
     */
    public function emitir(MercadoPagoPayment $p, array $dados, User $admin): array
    {
        $valor = round((float) $dados['valor'], 2);
        if ($valor <= 0 || $valor > (float) $p->valor) {
            throw new EmissaoRecusada('O valor da nota precisa ser maior que zero e até o valor pago.');
        }

        if ($this->tributosVencidos()) {
            throw new EmissaoRecusada(self::TRIBUTOS_VENCIDOS);
        }

        // Dois envios ao mesmo tempo (duplo clique, aba duplicada) passariam os dois pela checagem de
        // nota ativa antes de qualquer um criar a nota: o lock serializa por pagamento.
        $lock = Cache::lock('nfse:pagamento:'.$p->id, 120);
        if (! $lock->get()) {
            throw new EmissaoRecusada('Já há uma emissão em andamento para este pagamento. Aguarde e recarregue.');
        }

        try {
            return $this->emitirTravado($p, $dados, $admin, $valor);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function emitirTravado(MercadoPagoPayment $p, array $dados, User $admin, float $valor): array
    {
        try {
            if ($existente = $this->notaAtiva($p)) {
                throw new EmissaoRecusada('Este pagamento já tem a nota nº '.($existente['number'] ?? $existente['id']).'.');
            }

            $customer = $this->clienteTomador($p, $dados);
            $nota = $this->asaas->criarNota([
                'customer' => $customer,
                'serviceDescription' => $dados['descricao'],
                'observations' => (string) ($dados['observacoes'] ?? ''),
                'externalReference' => $this->referencia($p),
                'value' => $valor,
                'deductions' => 0,
                'effectiveDate' => now('America/Sao_Paulo')->toDateString(),
                'municipalServiceCode' => config('nfse.servico.codigo'),
                'municipalServiceName' => config('nfse.servico.nome'),
                'updatePayment' => false,
                'taxes' => config('nfse.tributos'),
            ]);
        } catch (RequestException|ConnectionException $e) {
            throw EmissaoRecusada::doAsaas($e);
        }

        // Agendada a nota existe e sai sozinha na data de hoje; autorizar só adianta. Falha aqui não
        // apaga o que já foi criado: vira aviso, e o log registra a nota mesmo assim.
        try {
            $nota = array_replace($nota, $this->asaas->autorizarNota((string) $nota['id']));
        } catch (RequestException|ConnectionException $e) {
            $nota['aviso'] = EmissaoRecusada::doAsaas($e)->getMessage().' A nota ficou agendada para hoje.';
        }

        $this->log->registrar($admin, $p->user, 'nfse_emitida', 'Nota fiscal emitida pelo console', [
            'pagamento_id' => $p->id,
            'nota_id' => $nota['id'] ?? null,
            'valor' => $valor,
            'tomador' => Documento::normalizar($dados['documento']),
        ]);

        return $nota;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EmissaoRecusada
     */
    public function cancelar(string $notaId, string $motivo, User $admin): array
    {
        try {
            $nota = $this->asaas->cancelarNota($notaId);
        } catch (RequestException|ConnectionException $e) {
            throw EmissaoRecusada::doAsaas($e);
        }

        $this->log->registrar($admin, null, 'nfse_cancelada', $motivo, ['nota_id' => $notaId]);

        return $nota;
    }

    /** @param  array<string, mixed>  $dados */
    private function clienteTomador(MercadoPagoPayment $p, array $dados): string
    {
        $documento = Documento::normalizar($dados['documento']);
        $pagador = $this->tomadorDoPagamento($p);

        if ($pagador['customer_id'] !== null && $pagador['documento'] === $documento) {
            return $pagador['customer_id'];
        }

        // Só reusa tomador criado PARA NOTA. O cliente de checkout de outra conta com o mesmo
        // documento não serve: a nota sairia com o nome e o e-mail dele, não os digitados.
        $referencia = PrefixoReferencia::NFSE.'tomador:'.$documento;
        $existente = $this->asaas->clientePorReferencia($referencia);
        if ($existente !== null) {
            return (string) $existente['id'];
        }

        $endereco = (array) ($dados['endereco'] ?? []);

        return (string) $this->asaas->criarCliente(array_filter([
            'name' => $dados['nome'],
            'cpfCnpj' => $documento,
            'email' => $dados['email'] ?? null,
            'postalCode' => $endereco['cep'] ?? null,
            'address' => $endereco['logradouro'] ?? null,
            'addressNumber' => $endereco['numero'] ?? null,
            'complement' => $endereco['complemento'] ?? null,
            'province' => $endereco['bairro'] ?? null,
            'externalReference' => $referencia,
            // A nota é entregue por nós; aviso automático do Asaas mandaria e-mail sem contexto.
            'notificationDisabled' => true,
        ], fn ($v) => $v !== null && $v !== ''))['id'];
    }

    /** @param  array<string, mixed>  $nota */
    private function inativa(array $nota): bool
    {
        return in_array($nota['status'] ?? null, self::INATIVAS, true);
    }
}
