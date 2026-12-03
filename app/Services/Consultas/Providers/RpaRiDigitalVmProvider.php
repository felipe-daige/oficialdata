<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/** Visualização própria, leitura gratuita. Contrato: docs/provedores/onr/README.md. */
class RpaRiDigitalVmProvider implements ConsultaProvider
{
    public const EM_ABERTO = 'RI_EM_ABERTO';

    public function __construct(private readonly RpaClient $rpa) {}

    public function nome(): string
    {
        return 'rpa_ridigital_vm';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug === 'ri/vm/pedir') {
            return app(\App\Services\Consultas\Cartorio\MatriculaOnrPedidoService::class)->pedir($params);
        }
        $protocolo = (string) ($params['protocolo'] ?? '');
        if ($slug !== 'ri/vm/conferir' || ! preg_match('/^VM\d{6,}$/D', $protocolo)) {
            return $this->resposta('fatal', 'Pedido de conferência inválido.');
        }
        $lista = $this->rpa->riVmListagem($protocolo);
        if (! in_array($lista['estado'] ?? '', ['SUCESSO', 'VAZIO'], true)) {
            return $this->resposta('retry', 'Não foi possível ler o pedido no ONR.');
        }
        foreach ((array) ($lista['pedidos'] ?? []) as $pedido) {
            if (($pedido['numero_pedido'] ?? '') !== $protocolo) {
                continue;
            }
            foreach ((array) ($pedido['itens'] ?? []) as $anexo) {
                $id = (string) ($anexo['anexo_id'] ?? '');
                if (! preg_match('/^\d{6,}$/D', $id) || ltrim(substr($protocolo, 2), '0') !== ltrim($id, '0')) {
                    return $this->resposta('retry', 'Identidade do documento divergente.');
                }
                $r = $this->rpa->riVmDocumento($protocolo, $id);
                if (($r['estado'] ?? '') === 'VAZIO') {
                    continue;
                }
                // O ONR só deixa baixar por 24 h depois de pronta, e o robô já procurou a cópia guardada
                // (pedido #167, 03/12/2026). Tentar de novo não traz o documento: falha definitiva, com estorno.
                if (($r['estado'] ?? '') === 'EXPIRADO') {
                    return $this->resposta('fatal', 'O ONR só deixa baixar a matrícula por 24 horas depois de pronta, e esse prazo acabou sem cópia guardada.', true);
                }
                if (($r['estado'] ?? '') !== 'SUCESSO' || ($r['protocolo'] ?? '') !== $protocolo || ($r['anexo_id'] ?? '') !== $id) {
                    return $this->resposta('retry', 'O download do ONR não foi confirmado.');
                }
                if (! $this->arquivoIntegro($r, $protocolo)) {
                    return $this->resposta('retry', 'O arquivo do ONR não passou na conferência de integridade.');
                }
                $texto = Process::timeout(20)->run(['pdftotext', '-q', Storage::disk('local')->path($r['arquivo']), '-']);
                if (! $texto->successful()) {
                    return $this->resposta('retry', 'Não foi possível ler a prova do PDF.');
                }
                if (! self::prova($texto->output())) {
                    continue;
                }
                $r['numero_pedido'] = $protocolo;
                $r['prova'] = ['achado' => true, 'tipo' => 'carimbo_visualizacao', 'codigo' => null];

                return new RespostaProvider('sucesso', 200, ['data' => [$r]], billable: false, price: 0.0, origemRespondeu: true);
            }
        }

        return $this->resposta('nao_encontrado', self::EM_ABERTO.': a matrícula ainda não está disponível.', true);
    }

    public static function prova(string $texto): bool
    {
        return preg_match('/SOLICITADO\s+POR\s*:/iu', $texto) === 1
            || preg_match('/Visualiza[çc][ãa]o\s+disponibilizada\s+pelo\s+RI\s+Digital/iu', $texto) === 1;
    }

    public function arquivoIntegro(array $r, string $protocolo): bool
    {
        $arquivo = (string) ($r['arquivo'] ?? '');
        if (! preg_match('~^rpa/ridigital/vm/'.preg_quote($protocolo, '~').'/[0-9a-f-]+\.pdf$~D', $arquivo)
            || ! Storage::disk('local')->exists($arquivo)) {
            return false;
        }
        $bytes = Storage::disk('local')->get($arquivo);

        return str_starts_with($bytes, '%PDF-') && hash_equals(hash('sha256', $bytes), (string) ($r['sha256'] ?? ''));
    }

    private function resposta(string $status, string $mensagem, ?bool $respondeu = null): RespostaProvider
    {
        return new RespostaProvider($status, 0, ['errors' => [$mensagem], 'data' => []], $mensagem,
            billable: false, price: 0.0, origemRespondeu: $respondeu);
    }
}
