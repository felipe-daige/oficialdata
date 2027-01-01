<?php

namespace App\Services\Investigacao;

use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Support\AccountContext;
use App\Support\Documento;
use App\Support\Reports\LaudoImovel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Só o documento entregue e a leitura já existente na conta. Abrir o lote nunca pede uma leitura. */
final class MatriculaLoteEstudio
{
    public function __construct(private readonly CadastroPessoaEstudio $cadastro) {}

    public function ler(ConsultaResultado $resultado, AccountContext $conta, ?MatriculaLeitura &$leitura = null, bool $inteiroTeor = false): ?array
    {
        $documento = LeituraMatriculaService::documentoDoResultado($resultado);
        if (! $documento || (! $inteiroTeor && $documento['fonte'] === 'registradores_certidao')) {
            return null;
        }

        $fonte = $documento['fonte'];
        $arquivo = $documento['path'];
        $bloco = $resultado->resultado_dados[$fonte];
        if (! str_starts_with($arquivo, 'comprovantes/'.$conta->owner()->id.'/')
            || isset($resultado->resultado_dados['_fontes_erro'][$fonte])
            || ! Storage::disk('local')->exists($arquivo)) {
            return null;
        }

        $liberada = LeituraMatriculaService::liberadoPara($conta->actor());
        $leitura = $liberada ? LeituraMatriculaService::leituraDoArquivo($conta->account()->id, $arquivo) : null;
        $dados = $leitura?->concluida() ? $leitura->leitura : [];
        $imovel = $dados['imovel'] ?? [];
        $local = $bloco['dados'] ?? [];
        $donos = collect($dados['proprietarios_atuais'] ?? [])->filter(fn ($p) => filled($p['nome'] ?? null))->values();

        // Só o documento completo de um titular atual vincula a ficha da própria conta.
        // A leitura não envia CPF ou CNPJ ao navegador.
        $usuario = $conta->owner()->id;
        $documentos = $donos->map(fn ($p) => strtoupper(preg_replace('/[.\/\s-]/', '', (string) ($p['documento'] ?? ''))))
            ->filter(fn ($doc) => Documento::valido($doc) && Documento::normalizar($doc) === $doc);
        $fichas = $documentos->isEmpty() ? [] : $this->cadastro->existentes($usuario, $documentos->all());

        // O endereço do cartório confirmado no pedido. Com ele, a certidão sai sem perguntar de novo.
        $alvo = $resultado->resultado_dados['_alvo_contexto'] ?? [];
        $pedido = [
            'uf' => $alvo['imovel_uf'] ?? null, 'municipio' => $alvo['imovel_municipio'] ?? null,
            'cartorio' => $alvo['imovel_cartorio'] ?? null, 'matricula' => $alvo['imovel_matricula'] ?? null,
        ];

        return [
            'resultado_id' => $resultado->id,
            'pedido' => in_array(null, $pedido, true) || $this->certidaoPedida($usuario, $alvo) ? null : $pedido,
            'pessoa_id' => DB::table('pessoa_origens')->where([
                'user_id' => $usuario, 'tipo' => 'resultado', 'referencia' => (string) $resultado->id,
            ])->whereNull('investigacao_id')->value('pessoa_id'),
            'pdf' => route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => $fonte], false),
            'cartorio' => $imovel['cartorio'] ?? $local['cartorio'] ?? null,
            'data' => $dados['documento']['emitido_em'] ?? $resultado->consultado_em?->setTimezone('America/Sao_Paulo')->format('d/m/Y'),
            'matricula' => $imovel['matricula'] ?? $bloco['identificadores']['matricula'] ?? null,
            'area' => $imovel['area'] ?? $local['area'] ?? null,
            'cidade' => implode('/', array_filter([$local['municipio'] ?? null, $local['uf'] ?? null])),
            'preco' => $liberada && (! $leitura || $leitura->semLeitura()) ? LeituraMatriculaService::preco() : null,
            'leitura_id' => $leitura?->id,
            'status' => $leitura?->status,
            'donas' => $donos->isNotEmpty() && $donos->every(fn ($p) => preg_match('/^(casada|solteira|divorciada|viúva|separada)\b/iu', trim($p['estado_civil'] ?? ''))),
            'donos' => $donos->map(fn ($p, $i) => [
                'nome' => $p['nome'], 'fracao' => $p['fracao'] ?? null,
                'pessoa_id' => $fichas[$documentos[$i] ?? ''] ?? null,
            ])->all(),
            'onus' => array_map(fn ($o) => [
                'tipo' => LeituraMatricula::TIPOS_ONUS[$o['tipo'] ?? ''] ?? 'Ônus',
                'ato' => $o['ato'] ?? null, 'valor' => $o['valor'] ?? null, 'desde' => $o['data'] ?? null,
                'explicacao' => LaudoImovel::orientacaoOnus($o['tipo'] ?? '')[0],
            ], $dados['onus_vigentes'] ?? []),
        ];
    }

    /** O inteiro teor do mesmo registro já entregue ou em emissão na conta. */
    private function certidaoPedida(int $usuario, array $alvo): bool
    {
        $consulta = ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $usuario))
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->whereNotNull('resultado_dados->registradores_certidao')
            ->whereNull('resultado_dados->_fontes_erro->registradores_certidao');
        foreach (['imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf'] as $campo) {
            $consulta->where('resultado_dados->_alvo_contexto->'.$campo, (string) $alvo[$campo]);
        }

        return $consulta->exists();
    }
}
