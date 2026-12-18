<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Compra avulsa da Ficha do Imóvel (docs/produtos/ficha-do-imovel.md). */
class FichaPedido extends Model
{
    public const AGUARDANDO_PAGAMENTO = 'aguardando_pagamento';

    public const EM_PRODUCAO = 'em_producao';

    public const PRONTO = 'pronto';

    /** Pix não pago em 24 h: a cobrança é cancelada no Asaas. */
    public const EXPIRADO = 'expirado';

    /** Cadeia dominial: pedido grátis esperando o cartório informar o valor. Sem Pix. */
    public const AGUARDANDO_ORCAMENTO = 'aguardando_orcamento';

    /** Cadeia dominial: o cartório informou o valor; espera o "Aprovar e pagar" do cliente. */
    public const ORCADO = 'orcado';

    /** Como o cliente e o admin leem cada status. */
    public const ROTULOS = [self::AGUARDANDO_PAGAMENTO => 'Aguardando o Pix', self::EM_PRODUCAO => 'Em produção', self::PRONTO => 'Pronto',
        self::ATENCAO => 'Em análise pela equipe', self::EXPIRADO => 'Expirado',
        self::AGUARDANDO_ORCAMENTO => 'Esperando o cartório', self::ORCADO => 'Esperando sua aprovação'];

    /** Pago e parado: uma pessoa decide, inclusive a devolução do Pix. Nada volta sozinho. */
    public const ATENCAO = 'atencao';

    public const MOTIVO_PIX_TARDIO = 'Pago depois de expirar';

    /** Tamanho do código do pedido no endereço da área. */
    public const CODIGO = 12;

    public function reconsulta(): ?self
    {
        return self::where('user_id', $this->user_id)->where('produto', 'documento-processos')
            ->where('dados->reconsultar', 'ficha-'.$this->id)->where('status', '!=', self::EXPIRADO)->latest('id')->first();
    }

    /**
     * O código do pedido no endereço (`/app/pedido/{codigo}`): o começo do token sorteado. Só vale dentro da conta, que
     * já se identificou; quem abre sem conta usa o token inteiro do e-mail.
     */
    public function codigo(): string
    {
        return substr((string) $this->token, 0, self::CODIGO);
    }

    /** O endereço do pedido na área, o mesmo do Pix ao resultado. */
    public function naArea(): string
    {
        return \App\Support\Ficha\MarcaFicha::url('/app/pedido/'.$this->codigo());
    }

    /** @param  Builder<self>  $consulta */
    public function scopeDoCodigo(Builder $consulta, string $codigo): Builder
    {
        // O código entra no LIKE: só letra e número, que é o que o token tem.
        return $consulta->where('token', 'like', preg_replace('/[^A-Za-z0-9]/', '', $codigo).'%');
    }

    /** O webhook marca pago_em também quando um Pix tardio fica no saldo sem abrir o pedido. */
    public function scopeVendas(Builder $consulta): Builder
    {
        return $consulta->whereNotNull('pago_em')->where('status', '!=', self::EXPIRADO)
            ->where(fn (Builder $q) => $q->whereNull('motivo_atencao')->orWhere('motivo_atencao', 'not like', self::MOTIVO_PIX_TARDIO.'%'));
    }

    protected $fillable = ['token', 'produto', 'user_id', 'autor_user_id', 'status', 'dados', 'valor', 'emolumento', 'pagamento_id',
        'relatorio_pedido_id', 'protocolo_oficialdata', 'arquivo_path', 'pdf_expira_em', 'devolvido', 'motivo_atencao', 'pago_em', 'avisado_pronto_em', 'alertado_em'];

    protected function casts(): array
    {
        return ['protocolo_oficialdata' => 'integer', 'pdf_expira_em' => 'datetime', 'devolvido' => 'float', 'dados' => 'array', 'valor' => 'float', 'emolumento' => 'float', 'pago_em' => 'datetime', 'avisado_pronto_em' => 'datetime', 'alertado_em' => 'datetime'];
    }

    /** Mescla a partir da linha atual para preservar dados gravados em paralelo, como a resolução do admin. */
    public function alterarDados(callable $alterar): void
    {
        DB::transaction(function () use ($alterar) {
            $atual = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $dados = $alterar((array) $atual->dados);
            $atual->update(['dados' => $dados]);
            $this->dados = $dados;
            $this->syncOriginalAttribute('dados');
        });
    }

    /** Como o pedido aparece para o comprador, sem dado pessoal de terceiro. */
    public function descricao(): string
    {
        $d = (array) $this->dados;
        if (($d['tipo'] ?? null) === 'bens') {
            return 'Busca em '.implode(', ', (array) ($d['ufs'] ?? []));
        }
        // Sem nome: a descrição fica no extrato depois que a retenção apaga o inquilino e o fiador.
        if (($d['tipo'] ?? null) === 'locacao') {
            return 'Locação em '.($d['uf'] ?? '').(isset($d['fiador']) ? ', com fiador' : '');
        }
        if (($d['tipo'] ?? null) === 'documento' && isset($d['certidao'])) {
            $c = (array) $d['certidao'];

            return (\App\Support\Onr\CertidoesRiTipo::produto((string) ($c['chave'] ?? ''))['nome'] ?? 'Certidão do imóvel')
                .(isset($c['campos']['matricula']) ? ', matrícula '.$c['campos']['matricula'] : '').', '.($c['municipio'] ?? '').', '.($c['uf'] ?? '');
        }
        if (($d['tipo'] ?? null) === 'documento' && isset($d['qualificada'])) {
            $n = count((array) ($d['qualificada']['cartorios'] ?? []));

            return 'Pesquisa qualificada em '.($d['qualificada']['municipio'] ?? '').', '.($d['uf'] ?? '').', '.$n.' '.($n === 1 ? 'cartório' : 'cartórios');
        }
        if (($d['tipo'] ?? null) === 'documento' && isset($d['leitura'])) {
            return 'Matrícula enviada em PDF';
        }
        if (($d['tipo'] ?? null) === 'documento' && isset($d['iptu'])) {
            return trim('IPTU, inscrição '.($d['iptu']['inscricao'] ?? '').', '.($d['iptu']['municipio'] ?? '').', '.($d['iptu']['uf'] ?? ''), ', ');
        }
        if (($d['tipo'] ?? null) === 'documento' && isset($d['pessoa']) && (\App\Support\Ficha\DocumentosFicha::buscar((string) ($d['documento'] ?? ''))['campos'] ?? null) === 'consulta-pessoa') {
            if ($d['documento'] === \App\Services\Api\DocumentosPessoaApi::NACIONAL) {
                return 'Busca nacional de processos';
            }

            return \App\Services\Api\DocumentosPessoaApi::semEstado($d['documento']) ? 'Consulta nacional' : 'Consulta em '.($d['uf'] ?? '');
        }
        if (($d['tipo'] ?? null) === 'documento' && isset($d['pessoa'])) {
            return 'Pesquisa em '.($d['uf'] ?? '');
        }

        return 'Matrícula '.data_get($d, 'imovel.matricula').', '.data_get($d, 'imovel.municipio').', '.data_get($d, 'imovel.uf');
    }

    /** O PDF para o comprador: a cópia da Ficha (papel ficha) ou o do relatório no mesmo banco. */
    public function pdf(): ?string
    {
        return $this->arquivo_path ?? $this->relatorio?->arquivo_path;
    }

    /** O nome do arquivo baixado: "Processos - Maria da Silva.pdf" na consulta de pessoa; nos outros, o número do pedido. */
    public function nomeArquivo(): string
    {
        $d = (array) $this->dados;
        $doc = ($d['tipo'] ?? null) === 'documento' ? (string) (\App\Support\Ficha\DocumentosFicha::buscar((string) ($d['documento'] ?? ''))['doc'] ?? '') : '';
        // Sem barra, aspas nem controle: o nome vem do cliente e vai no cabeçalho da resposta.
        $nome = trim(\Illuminate\Support\Str::squish((string) preg_replace('/[^\p{L}\p{N} .&-]+/u', ' ', \App\Support\Reports\LaudoImovel::nome((string) data_get($d, 'pessoa.nome')))), ' .');
        $consulta = \App\Support\Reports\LaudoPessoa::CONSULTAS[$doc] ?? null;

        return $consulta !== null && $nome !== '' ? ($doc === 'processos' ? 'Processos' : $consulta).' - '.mb_substr($nome, 0, 80).'.pdf' : 'ficha-do-imovel-'.$this->id.'.pdf';
    }

    public function pdfExpiraEm(): ?\Carbon\CarbonImmutable
    {
        $em = $this->pdf_expira_em?->toIso8601String() ?? data_get($this->relatorio?->composicao, 'retencao.expira_em');

        return $em ? \Carbon\CarbonImmutable::parse($em) : null;
    }

    /** A conta que paga e vê o pedido (o dono, quando há equipe). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Quem pediu: o próprio dono, um colega da equipe ou o comprador avulso. Nulo em pedido antigo. */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_user_id');
    }

    public function relatorio(): BelongsTo
    {
        return $this->belongsTo(RelatorioPedido::class, 'relatorio_pedido_id');
    }

    public function pagamento(): BelongsTo
    {
        return $this->belongsTo(MercadoPagoPayment::class, 'pagamento_id');
    }
}
