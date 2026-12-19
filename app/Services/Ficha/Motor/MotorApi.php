<?php

namespace App\Services\Ficha\Motor;

use App\Models\FichaPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use App\Support\Ficha\ConsultasAssinante;
use App\Support\Ficha\ProdutosFicha;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Os relatórios pela API da OficialData (docs/plataforma/api/relatorios.md). ÚNICO ponto da Ficha que
 * fala com ela.
 *
 * O dinheiro do cliente anda aqui, no banco da Ficha: o débito sai do saldo dele antes do envio, e o
 * que a OficialData devolveria volta para ele ({@see situacao()}). A conta parceira não paga nada.
 */
class MotorApi implements MotorRelatorios
{
    private const SEM_PRECO = 'Não conseguimos calcular o preço agora. Tente de novo em instantes.';

    /** Piso do "Já tenho a matrícula" com o desconto do plano: a leitura custa centavos, mas não é de graça. */
    public const PISO_LEITURA = 4.90;

    public function __construct(private SaldoService $saldo, private EntitlementService $entitlements) {}

    public function orcar(User $dono, array $pedido): array
    {
        // "Já tenho a matrícula": preço fechado da Ficha, sem cartório; o plano dá o desconto com piso.
        if ($this->documento($pedido) === 'leitura-matricula') {
            $preco = round((float) config('cartorio.leitura_matricula.preco', 14.90), 2);

            return $this->comDesconto($dono, ['nosso' => $preco, 'emolumento' => 0.0, 'total' => $preco, 'desconto_sobre' => $preco, 'piso' => self::PISO_LEITURA, 'liberado' => true]);
        }
        [$rota, $corpo] = $this->corpo($pedido);
        try {
            $r = $this->http()->post("/v1/orcamento/{$rota}", $corpo);
        } catch (\Throwable $e) {
            report($e);
            throw new RuntimeException(self::SEM_PRECO);
        }
        if ($r->status() === 422) {
            throw new RuntimeException($this->motivo($r) ?? self::SEM_PRECO);
        }
        $p = (array) $r->json('data.0');
        // Certidão por tipo e pesquisa qualificada: o robô cota e o preço chega por `cotacao()`.
        if (in_array($this->documento($pedido), ['certidao', 'qualificada', 'monitor', 'eprotocolo'], true)) {
            if (! $r->successful() || (int) ($p['cotacao'] ?? 0) === 0) {
                report(new RuntimeException('ficha: cotação da certidão respondeu '.$r->status()));
                throw new RuntimeException(self::SEM_PRECO);
            }

            return ['cotando' => true, 'cotacao' => (int) $p['cotacao']];
        }
        if (! $r->successful() || ! isset($p['nosso'], $p['emolumento'])) {
            report(new RuntimeException('ficha: orçamento da API respondeu '.$r->status()));
            throw new RuntimeException(self::SEM_PRECO);
        }

        $preco = $this->comDesconto($dono, $p);
        $exclusivo = ConsultasAssinante::preco($dono, $this->documento($pedido) ?? '');
        if ($exclusivo !== null && $preco['emolumento'] === 0.0 && isset($p['piso'])) {
            // Mantém a cotação original da API e respeita o piso, sem acumular descontos.
            $preco['total'] = $preco['nosso'] = min($preco['nosso'], max($exclusivo, (float) $p['piso']));
        }
        if (isset($pedido['reconsultar'])) {
            if (empty($p['fontes']) || ! is_array($p['fontes'])) {
                throw new RuntimeException(self::SEM_PRECO);
            }
            $preco['fontes'] = $p['fontes'];
        }

        return $preco;
    }

    public function cotacao(User $dono, int $id): array
    {
        try {
            $r = $this->http()->get("/v1/orcamento/certidao/cotacoes/{$id}");
        } catch (\Throwable $e) {
            report($e);
            throw new RuntimeException(self::SEM_PRECO);
        }
        $p = (array) $r->json('data.0');
        if ($r->status() === 404) {
            throw new RuntimeException('Não achamos esta cotação. Veja o valor de novo.');
        }

        return match ($p['status'] ?? null) {
            'cotando' => ['cotando' => true, 'cotacao' => $id],
            'cotada' => $this->comDesconto($dono, $p),
            'vencida' => throw new RuntimeException('O preço venceu. Veja o valor de novo.'),
            default => throw new RuntimeException(is_string($p['motivo'] ?? null) && $p['motivo'] !== '' ? $p['motivo'] : self::SEM_PRECO),
        };
    }

    /**
     * O desconto do plano vale só sobre uma parte e tem piso de custo: a conta da OficialData.
     *
     * @param  array<string, mixed>  $p  o preço da API
     * @return array{nosso: float, emolumento: float, total: float, liberado: bool}
     */
    private function comDesconto(User $dono, array $p): array
    {
        $nosso = (float) $p['nosso'];
        $sobre = (float) ($p['desconto_sobre'] ?? 0);
        $margem = $dono->exists ? $this->entitlements->margemRelatorios($dono) : null;
        if (($margem['tipo'] ?? null) === 'desconto' && $sobre > 0) {
            $com = min($sobre, max(round($sobre * (1 - (float) $margem['valor'] / 100), 2), (float) ($p['piso'] ?? 0)));
            $nosso = round($nosso - $sobre + $com, 2);
        }
        $emolumento = round((float) $p['emolumento'], 2);

        return ['nosso' => $nosso, 'emolumento' => $emolumento, 'total' => round($nosso + $emolumento, 2), 'liberado' => (bool) ($p['liberado'] ?? false),
            'motivo' => isset($p['motivo']) ? (string) $p['motivo'] : null,
            // O total da API, antes do desconto do plano: a consulta da pessoa o manda de volta no pedido.
            'cotado' => isset($p['total']) ? round((float) $p['total'], 2) : null];
    }

    public function vende(array $pedido, array $preco): bool
    {
        return (bool) ($preco['liberado'] ?? false);
    }

    public function abrir(FichaPedido $pedido): void
    {
        $debito = $this->saldo->debitar($pedido->user, $pedido->valor, RelatorioPedidoService::TIPO_LANCAMENTO,
            (ProdutosFicha::nomeDe($pedido->produto) ?? 'Relatório').' · pedido '.$pedido->id.' · '.$pedido->descricao(),
            $pedido, parcelaSemCortesia: $pedido->emolumento);
        if ($debito === false) {
            throw new RuntimeException('saldo_insuficiente');
        }
        $pedido->update(['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now()]);
    }

    /**
     * "Gerar com a minha marca" (16/12/2026): o laudo da consulta de pessoa já entregue, de novo, com a marca da imobiliária.
     * A OficialData não cobra; quem cobra, ou não, é a Ficha (`PdfComMarca`).
     *
     * @param  array{nome: string, contato: ?string, logo: ?string}  $marca  logo em base64
     */
    public function comMarca(FichaPedido $pedido, array $marca): string
    {
        $pdf = $this->http()->timeout(120)->post($this->base($pedido).$pedido->protocolo_oficialdata.'/marca', ['marca_cliente' => $marca])->throw()->body();
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('A OficialData não devolveu um PDF.');
        }

        return $pdf;
    }

    public function enviar(FichaPedido $pedido): void
    {
        if ($this->documento((array) $pedido->dados) === 'cadeia') {
            $this->enviarCadeia($pedido);

            return;
        }
        if ($pedido->protocolo_oficialdata !== null) {
            return;
        }
        [$rota, $corpo] = $this->corpo((array) $pedido->dados);
        $documento = $this->documento((array) $pedido->dados);
        // A referência é a idempotência do lado de lá: timeout nosso e reenvio dão no mesmo relatório.
        // Prazo curto: isto roda dentro do aviso de pagamento do Asaas, que não pode ficar pendurado. Se
        // estourar, o `conferir` reenvia com a mesma referência. O documento é o do cartório: sem marca.
        // Certidão por tipo que ainda está sendo cotada volta sem protocolo: o `conferir` repete.
        $r = $this->http()->timeout(20)->post($documento ? '/v1/documentos/'.preg_replace('#^documento/#', '', $rota) : "/v1/relatorios/{$rota}",
            $corpo + ['referencia' => 'ficha-'.$pedido->id, 'emolumento_max' => $pedido->emolumento]
            // A consulta de pessoa já leva `marca: ficha` no corpo. Sai só com a marca da Ficha: a da imobiliária vem depois, no
            // botão "Gerar com a minha marca" (16/12/2026).
            + ($documento ? array_filter(['cotacao' => $pedido->dados['cotacao'] ?? null]) : ['marca' => 'ficha']));
        if ($r->status() === 422) {
            throw new RecusaMotor($this->motivo($r) ?? 'A OficialData recusou o pedido.');
        }
        $protocolo = (int) $r->json('data.0.protocolo');
        if (! $r->successful() || $protocolo === 0) {
            throw new RuntimeException('ficha: envio do pedido '.$pedido->id.' respondeu '.$r->status());
        }
        $pedido->update(['protocolo_oficialdata' => $protocolo]);
    }

    /**
     * O título do e-Protocolo sobe pela API de anexos da OficialData (com o token da conta parceira) e volta o código que a
     * cotação usa. O arquivo fica lá; aqui ele não é guardado.
     *
     * @throws RuntimeException mensagem pronta para a tela
     */
    public function anexo(\Illuminate\Http\UploadedFile $arquivo): string
    {
        try {
            $r = $this->http()->timeout(60)->attach('arquivo', (string) file_get_contents($arquivo->getRealPath()), 'titulo.pdf')->post('/v1/anexos');
        } catch (\Throwable $e) {
            report($e);
            throw new RuntimeException('Não conseguimos receber o PDF agora. Tente de novo em instantes.');
        }
        $anexo = (string) $r->json('data.0.anexo');
        if (! $r->successful() || $anexo === '') {
            throw new RuntimeException($this->motivo($r) ?? 'Não conseguimos receber o PDF agora. Tente de novo em instantes.');
        }

        return $anexo;
    }

    public function situacao(FichaPedido $pedido): array
    {
        $d = (array) $this->http()->get($this->base($pedido).$pedido->protocolo_oficialdata)->throw()->json('data.0');

        return ['status' => $d['status'] ?? null, 'motivo' => $d['motivo'] ?? null, 'em_conferencia' => (bool) ($d['em_conferencia'] ?? false),
            // Posso alugar?: a matrícula do fiador em conferência e, depois, se ela chegou tarde.
            'fiador_conferencia' => (bool) ($d['fiador_em_conferencia'] ?? false), 'fiador_tardio' => (bool) ($d['fiador_documento_tardio'] ?? false),
            'devolvido' => (float) ($d['devolvido'] ?? 0), 'preco' => (float) ($d['preco'] ?? 0),
            // A parte do devolvido que é cartório (volta inteira); nula na API antiga, que não a separava.
            'devolvido_cartorio' => isset($d['devolvido_cartorio']) ? (float) $d['devolvido_cartorio'] : null,
            // Ao vivo, para a tela de processamento. Não fica guardado no pedido.
            'andamento' => is_array($d['andamento'] ?? null) ? $d['andamento'] : null,
            'etapa' => $d['etapa'] ?? null, 'resultado' => is_array($d['resultado'] ?? null) ? $d['resultado'] : null,
            // Leitura inclusa na matrícula: `lendo`, `concluida` ou `indisponivel`.
            'leitura' => is_array($d['leitura'] ?? null) ? $d['leitura'] : null,
            // Vigia até a escritura: agenda, rodadas e avisos, em todo status.
            'vigia' => is_array($d['vigia'] ?? null) ? $d['vigia'] : null,
            // Monitor da matrícula: protocolo, período e, no fim, o motivo (`ocorrencia` ou `prazo`).
            'monitor' => is_array($d['monitor'] ?? null) ? $d['monitor'] : null,
            // e-Protocolo: o protocolo no cartório e a situação.
            'protocolo' => is_array($d['protocolo_cartorio'] ?? null) ? $d['protocolo_cartorio'] : null,
            // Cadeia orçada: o preço ao cliente já com o desconto do plano do dono, mais a versão e o prazo.
            'orcamento' => is_array($d['orcamento'] ?? null) ? $this->comDesconto($pedido->user, $d['orcamento'])
                + ['versao' => (string) $d['orcamento']['versao'], 'vence_em' => (string) $d['orcamento']['vence_em']] : null];
    }

    /**
     * Cadeia dominial: sem protocolo, pede o orçamento (grátis); pago, aprova o orçamento com a versão que o cliente
     * viu e o cartório que ele pagou. As duas chamadas são idempotentes do lado de lá.
     */
    private function enviarCadeia(FichaPedido $pedido): void
    {
        $dados = (array) $pedido->dados;
        if ($pedido->protocolo_oficialdata === null) {
            [, $corpo] = $this->corpo($dados);
            $r = $this->http()->timeout(20)->post('/v1/documentos/cadeia', $corpo + ['referencia' => 'ficha-'.$pedido->id]);
            if ($r->status() === 422) {
                throw new RecusaMotor($this->motivo($r) ?? 'A OficialData recusou o pedido.');
            }
            $protocolo = (int) $r->json('data.0.protocolo');
            if (! $r->successful() || $protocolo === 0) {
                throw new RuntimeException('ficha: pedido de orçamento '.$pedido->id.' respondeu '.$r->status());
            }
            $pedido->update(['protocolo_oficialdata' => $protocolo]);

            return;
        }
        if ($pedido->status !== FichaPedido::EM_PRODUCAO || ($dados['aprovado'] ?? false)) {
            return;
        }
        $r = $this->http()->timeout(20)->post('/v1/documentos/'.$pedido->protocolo_oficialdata.'/aprovar',
            ['versao' => (string) data_get($dados, 'orcamento.versao'), 'emolumento_max' => $pedido->emolumento]);
        if ($r->status() === 422) {
            throw new RecusaMotor($this->motivo($r) ?? 'A OficialData recusou a aprovação.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('ficha: aprovação do pedido '.$pedido->id.' respondeu '.$r->status());
        }
        $pedido->alterarDados(fn (array $atual) => array_replace($atual, ['aprovado' => true]));
    }

    public function receber(FichaPedido $pedido): void
    {
        if ($pedido->arquivo_path !== null) {
            return;
        }
        $documento = $this->documento((array) $pedido->dados) !== null;
        $pdf = $this->http()->timeout(120)->get($this->base($pedido).$pedido->protocolo_oficialdata.($documento ? '/arquivo' : '/documento'))->throw()->body();
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('ficha: o documento do pedido '.$pedido->id.' não é PDF.');
        }
        // O documento do cartório não traz prazo de retenção na API: vale o da Ficha.
        $expira = $documento ? null : $this->http()->get($this->base($pedido).$pedido->protocolo_oficialdata)->throw()->json('data.0.documento_expira_em');
        $caminho = 'ficha/pdfs/'.$pedido->id.'-'.Str::random(20).'.pdf';
        Storage::disk('local')->put($caminho, $pdf);
        $pedido->update(['arquivo_path' => $caminho,
            'pdf_expira_em' => $expira ? CarbonImmutable::parse($expira)->utc() : now()->addMonthsNoOverflow(\App\Services\Ficha\PedidoFichaService::MESES_DADOS)]);
    }

    public function opcoes(): array
    {
        $vazio = ['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => [], 'vigia_ufs' => [], 'consultas_pessoa' => [], 'consultas_pessoa_tribunais' => []];
        $opcoes = Cache::get('ficha-motor-opcoes');
        if ($opcoes === null) {
            try {
                $opcoes = array_intersect_key((array) $this->http()->timeout(10)->get('/v1/relatorios/opcoes')->throw()->json('data.0'), $vazio);
                Cache::put('ficha-motor-opcoes', $opcoes, now()->addHour());
                // Cópia longa: a vitrine não pode cair nem perder o preço com a API fora.
                Cache::put('ficha-motor-opcoes-reserva', $opcoes, now()->addDays(30));
            } catch (\Throwable $e) {
                report($e);
                $opcoes = Cache::get('ficha-motor-opcoes-reserva', []);
                Cache::put('ficha-motor-opcoes', $opcoes, now()->addMinute());
            }
        }

        return $opcoes + $vazio;
    }

    /**
     * A rota (depois de `/v1/orcamento/`) e o corpo, no formato da API.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function corpo(array $pedido): array
    {
        if (($doc = $this->documento($pedido)) === 'cadeia') {
            return ['cadeia', ['imovel' => $pedido['imovel']] + array_filter(['solicitante' => $pedido['solicitante'] ?? null])];
        }
        if ($doc === 'leitura-matricula') {
            return ['documento/leitura-matricula', ['anexo' => data_get($pedido, 'leitura.anexo')]];
        }
        if ($doc === 'qualificada') {
            return ['documento/pesquisa-qualificada', ['documento' => $pedido['pessoa']['documento'], 'nome' => $pedido['pessoa']['nome'], 'uf' => $pedido['uf'],
                'municipio' => $pedido['qualificada']['municipio'], 'cartorios' => array_map('intval', (array) $pedido['qualificada']['cartorios'])]];
        }
        if ($doc === 'eprotocolo') {
            $e = (array) $pedido['eprotocolo'];

            return ['documento/protocolo-eletronico', ['uf' => $e['uf'], 'municipio' => $e['municipio'], 'cartorio' => (int) $e['cartorio'],
                'servico' => $e['servico'], 'tipo_documento' => $e['tipo_documento'], 'data_titulo' => $e['data_titulo'], 'livro' => $e['livro'] ?? '',
                'folhas' => $e['folhas'] ?? '', 'titulo' => $e['titulo'], 'outorgantes' => (array) ($e['outorgantes'] ?? []),
                'outorgados' => (array) ($e['outorgados'] ?? [])] + array_filter(['tabeliao' => $e['tabeliao'] ?? null, 'solicitante' => $pedido['solicitante'] ?? null])];
        }
        if ($doc === 'monitor') {
            $m = (array) $pedido['monitor'];

            return ['documento/monitor-registral', ['uf' => $m['uf'], 'municipio' => $m['municipio'], 'cartorio' => (int) $m['cartorio'],
                'matricula' => $m['matricula']] + array_filter(['solicitante' => $pedido['solicitante'] ?? null])];
        }
        if ($doc === 'pesquisa-nacional') {
            return ['documento/pesquisa-nacional', ['documento' => $pedido['pessoa']['documento'], 'nome' => $pedido['pessoa']['nome'],
                'finalidade' => $pedido['pessoa']['finalidade'], 'ufs' => array_values((array) $pedido['ufs'])]];
        }
        if ($doc === 'certidao-iptu') {
            return ['documento/certidao-iptu', ['imovel' => ['prefeitura' => $pedido['iptu']['prefeitura'], 'inscricao' => $pedido['iptu']['inscricao']],
                'proprietario' => (array) $pedido['proprietario']]];
        }
        if ($doc === 'certidao') {
            $c = (array) $pedido['certidao'];

            return ['certidao/'.$c['chave'], ['uf' => $c['uf'], 'municipio' => $c['municipio'], 'cartorio' => $c['cartorio'], 'pedido_por' => $c['pedido_por'],
                'campos' => (array) $c['campos'], 'finalidade' => $c['finalidade']] + array_filter(['solicitante' => $pedido['solicitante'] ?? null])];
        }
        if ($doc !== null && \App\Services\Api\DocumentosPessoaApi::ehPessoa($doc)) {
            $p = (array) $pedido['pessoa'];

            // `marca: ficha`: o PDF do lote sai com a marca e o número do pedido da Ficha.
            // As consultas nacionais seguem sem UF; o CPF pelo nome, sem documento.
            return ["documento/{$doc}", array_filter(['documento' => $p['documento'] ?? null]) + ['nome' => $p['nome'], 'marca' => 'ficha']
                + array_intersect_key($pedido, ['reconsultar' => true, 'fontes' => true])
                + array_filter(['uf' => $pedido['uf'] ?? null, 'nascimento' => $p['nascimento'] ?? null, 'finalidade' => $p['finalidade'] ?? null, 'preco_cotado' => $pedido['cotado'] ?? null], fn ($v) => $v !== null && $v !== '')];
        }
        if ($doc !== null) {
            return ["documento/{$doc}", isset($pedido['pessoa'])
                ? ['documento' => $pedido['pessoa']['documento'], 'nome' => $pedido['pessoa']['nome'], 'finalidade' => $pedido['pessoa']['finalidade'], 'uf' => $pedido['uf']]
                // Matrícula e inteiro teor saem com a leitura inclusa (15/12/2026): o PDF vem na hora, ela vem depois.
                : array_filter(['imovel' => $pedido['imovel'], 'solicitante' => $pedido['solicitante'] ?? null])
                    + (in_array($doc, \App\Services\Api\LeituraDocumentoApi::DOCS, true) ? ['leitura' => true] : [])];
        }

        return match ($pedido['tipo'] ?? null) {
            'bens' => ['relatorio-bens', array_diff_key(FormatoBens::de($pedido), ['tipo' => 1, 'tipo_pessoa' => 1])],
            'locacao' => ['relatorio-inquilino', FormatoLocacao::de($pedido)],
            default => ['relatorio-imovel', array_diff_key($pedido, ['origem' => true])],
        };
    }

    /** O documento da API (`matricula`, `inteiro-teor`, `pesquisa-previa`), ou `null` para relatório. */
    private function documento(array $pedido): ?string
    {
        return ($pedido['tipo'] ?? null) === 'documento' ? \App\Support\Ficha\DocumentosFicha::buscar((string) $pedido['documento'])['doc'] ?? null : null;
    }

    private function base(FichaPedido $pedido): string
    {
        return match ($this->documento((array) $pedido->dados)) {
            null => '/v1/relatorios/',
            'leitura-matricula' => '/v1/documentos/leitura-matricula/',
            default => '/v1/documentos/',
        };
    }

    private function motivo(Response $r): ?string
    {
        $motivo = $r->json('errors.0') ?? collect((array) $r->json('errors'))->flatten()->first() ?? $r->json('message');

        return is_string($motivo) && $motivo !== '' ? $motivo : null;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('app.ficha_motor.url'), '/'))->withToken((string) config('app.ficha_motor.token'))
            ->acceptJson()->connectTimeout(5)->timeout(45);
    }
}
