<?php

namespace App\Services\Consultas;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\Cartorio\ExpedienteCartorio;
use App\Services\Consultas\Contracts\FonteEntregaEmHorasUteis;
use App\Services\Consultas\Contracts\FonteEsperaCurta;
use App\Support\Documento;
use App\Support\NomeFonte;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Apresentação somente de leitura. Aceite, agenda de conferência e entrega são estados distintos. */
class EsperaDocumentoPresenter
{
    public function __construct(private FonteRegistry $registry) {}

    public function snapshot(ConsultaLote $lote): array
    {
        $resultados = $lote->resultados()->get();
        $pedidos = CertidaoPedido::where('consulta_lote_id', $lote->id)
            ->where('user_id', $lote->user_id)->orderByDesc('id')->get()
            ->unique(fn ($p) => $this->celula($p->tipo, $p->alvo_tipo, $p->participante_id, $p->cliente_id, $p->alvo_documento));
        $itens = [];
        $vistos = [];

        foreach ($pedidos as $pedido) {
            $resultado = $resultados->first(fn ($r) => $this->mesmoAlvo($pedido, $r));
            $chave = $this->comercial($pedido->tipo);
            $vistos[($resultado?->id ?? 0).':'.$chave] = true;
            if (! $pedido->estaAberto()) {
                continue;
            }
            $dados = (array) ($resultado?->resultado_dados ?? []);
            $bloco = $this->bloco($dados, $chave);
            $itens[] = $this->item($lote, $chave, $bloco, $resultado, $pedido);
        }

        // Inclui Pesquisa Prévia e retornos diferidos antigos sem certidao_pedidos. A adesão é
        // pelo estado real, sem lista fechada de fontes nem dependência de pronta()/venda.
        $pesquisas = PesquisaPreviaPedido::where('user_id', $lote->user_id)
            ->whereIn('id', $resultados->flatMap(fn ($r) => collect((array) $r->resultado_dados)
                ->filter(fn ($d, $k) => $this->comercial((string) $k) === 'pesquisa_previa_bens' && is_array($d))
                ->pluck('pedido_id')->filter())->unique())->get()->keyBy('id');
        foreach ($resultados as $resultado) {
            foreach ((array) $resultado->resultado_dados as $chave => $bloco) {
                if (! is_array($bloco) || ($bloco['status_consulta'] ?? null) !== 'EM_EMISSAO' || str_starts_with($chave, '_')) {
                    continue;
                }
                $chave = $this->comercial($chave);
                $identidade = $resultado->id.':'.$chave;
                if (isset($vistos[$identidade])) {
                    continue;
                }
                $pesquisa = $chave === 'pesquisa_previa_bens' ? $pesquisas->get($bloco['pedido_id'] ?? null) : null;
                if ($pesquisa && ! in_array($pesquisa->estado, [PesquisaPreviaPedido::ENFILEIRADO, PesquisaPreviaPedido::CRIADO, PesquisaPreviaPedido::PAGO], true)) {
                    continue;
                }
                $vistos[$identidade] = true;
                $itens[] = $this->item($lote, $chave, $bloco, $resultado, pesquisa: $pesquisa);
            }
        }

        // A espera com foco só cabe quando o documento é tudo o que a tela tem a mostrar. Com outro
        // documento, outro alvo ou outra fonte no lote, um painel de página inteira por pedido
        // empurrava o resultado para trás de um clique: vira faixa compacta e a mesa fica aberta.
        $celulas = $resultados->sum(fn ($r) => collect(array_keys((array) (((array) $r->resultado_dados)['_fontes_meta'] ?? [])))
            ->map(fn ($k) => $this->comercial((string) $k))->unique()->count());
        $compacta = count($itens) > 1 || $resultados->count() > 1 || $celulas > count($itens);

        return ['itens' => $itens, 'compacta' => $compacta, 'assinatura' => hash('sha256', json_encode([$itens, $compacta])), 'total' => count($itens)];
    }

    private function item(ConsultaLote $lote, string $chave, array $bloco, ?ConsultaResultado $resultado, ?CertidaoPedido $pedido = null, ?PesquisaPreviaPedido $pesquisa = null): array
    {
        $contexto = (array) ($pedido?->alvo_contexto ?? []);
        $correlacao = (array) ($pedido?->correlacao ?? []);
        $inicio = $this->instante($correlacao['certidao_protocolo_confirmado_em'] ?? $correlacao['protocolado_em'] ?? null)
            ?? $this->instante($pedido?->solicitado_em ?? $bloco['consultado_em'] ?? $resultado?->consultado_em ?? $resultado?->created_at);
        $fonte = $this->registry->get($pedido?->tipo ?? $chave) ?? $this->registry->get($chave);
        $previsao = $this->instante($bloco['previsao_entrega_em'] ?? null);
        $prazo = 'Prazo de emissão não informado pela origem';
        $nota = 'Estamos acompanhando o pedido. A próxima conferência não é o prazo de entrega.';
        $expedienteLabel = null;
        $abertura = null;

        if ($fonte instanceof FonteEntregaEmHorasUteis) {
            // O registry compartilha instâncias: o prazo de um cliente não pode vazar para outro.
            $fonte = clone $fonte;
            $fonte->usarPrazoEntregaMinutos(isset($contexto['prazo_minutos']) ? (int) $contexto['prazo_minutos'] : null);
            $expediente = ExpedienteCartorio::de($fonte->expediente());
            $prazo = 'Prazo da origem: até '.$expediente->rotuloPrazo($fonte->prazoEntregaMinutos());
            $previsao ??= $inicio ? $expediente->somarMinutosUteis($inicio, $fonte->prazoEntregaMinutos()) : null;
            $expedienteLabel = $expediente->rotulo();
            $nota = 'Previsão calculada no expediente de referência, excluindo fins de semana e feriados cadastrados. A emissão pode ocorrer antes.';
            if (! $expediente->aberto(CarbonImmutable::now())) {
                $abertura = $this->data($expediente->proximaAbertura(CarbonImmutable::now()));
            }
        } elseif ($fonte instanceof FonteEsperaCurta) {
            $prazo = 'Normalmente em poucos minutos';
            $nota = 'Esse tempo é uma estimativa. O acompanhamento continua automaticamente.';
        }

        // O timeout de e-mail encerra o acompanhamento; nunca é convertido em SLA de emissão.
        $proxima = $pedido && ! $pedido->entregaPorEmail() ? $this->instante($pedido->proxima_verificacao_em) : null;
        $ultima = $this->instante($correlacao['medicao_entrega']['ultima_conferencia_sem_pdf_em'] ?? null)
            ?? $this->instante($pesquisa?->conferido_em);
        // updated_at também muda em claim/reagendamento; não prova consulta à origem.
        $protocolo = $correlacao['numero_pedido'] ?? $correlacao['numero_requerimento'] ?? $correlacao['numero_certidao']
            ?? $correlacao['protocolo'] ?? $bloco['identificadores']['numero_pedido'] ?? null;
        if (str_starts_with((string) $protocolo, 'AS-')) {
            $protocolo = null; // Número de atendimento interno não é protocolo da origem.
        }
        $finalizando = $pedido?->estado === CertidaoPedido::DISPONIVEL;
        $atrasado = $previsao?->isPast() ?? false;
        $documento = (string) ($pedido?->alvo_documento ?: $resultado?->alvo_documento);
        $alvo = isset($contexto['matricula']) ? 'Matrícula '.$contexto['matricula'] : ($documento !== '' ? Documento::formatar($documento) : null);
        $local = implode(' / ', array_filter([$contexto['municipio'] ?? null, $contexto['uf'] ?? null]));

        return [
            'id' => $pedido ? 'certidao-'.$pedido->id : 'resultado-'.$resultado?->id.'-'.$chave,
            'chave' => $chave, 'nome' => NomeFonte::de($chave), 'lote_id' => $lote->id,
            'alvo' => $alvo, 'local' => $local, 'protocolo' => $protocolo,
            'estado' => $finalizando ? 'Finalizando entrega' : ($atrasado ? 'Prazo da origem ultrapassado' : 'Em emissão'),
            'titulo' => $finalizando ? 'Estamos preparando seu documento para entrega' : 'Seu documento está sendo emitido',
            'prazo' => $prazo, 'previsao' => $this->data($previsao), 'previsao_iso' => $previsao?->toIso8601String(),
            'nota' => $nota, 'atrasado' => $atrasado, 'inicio' => $this->data($inicio),
            'ultima' => $this->data($ultima), 'proxima' => $this->data($proxima),
            'abertura' => $abertura, 'expediente' => $expedienteLabel,
            'email' => $pedido?->entregaPorEmail() ?? false, 'finalizando' => $finalizando,
        ];
    }

    private function bloco(array $dados, string $chave): array
    {
        foreach ($dados as $k => $d) {
            if ($this->comercial((string) $k) === $chave && is_array($d)) {
                return $d;
            }
        }

        return [];
    }

    private function comercial(string $chave): string
    {
        return array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true) ?: $chave;
    }

    private function celula(string $chave, ?string $tipo, ?int $participante, ?int $cliente, ?string $documento): string
    {
        return implode(':', [$this->comercial($chave), $tipo, $participante, $cliente, Documento::normalizar($documento ?? '')]);
    }

    private function mesmoAlvo(CertidaoPedido $pedido, ConsultaResultado $resultado): bool
    {
        if ($pedido->participante_id) {
            return (int) $pedido->participante_id === (int) $resultado->participante_id;
        }
        if ($pedido->cliente_id) {
            return (int) $pedido->cliente_id === (int) $resultado->cliente_id;
        }

        return filled($pedido->alvo_documento)
            && Documento::normalizar($pedido->alvo_documento) === Documento::normalizar($resultado->alvo_documento ?? '');
    }

    private function instante(mixed $valor): ?CarbonImmutable
    {
        if (! $valor) {
            return null;
        }
        try {
            return $valor instanceof CarbonInterface ? CarbonImmutable::instance($valor) : CarbonImmutable::parse($valor, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    private function data(?CarbonImmutable $data): ?string
    {
        return $data?->setTimezone('America/Sao_Paulo')->format('d/m/Y \à\s H\hi');
    }
}
