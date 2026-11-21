<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use App\Services\Api\BuscaNacional\ReaproveitamentoBuscaNacional;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Api\ResolvedorAlvoApi;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Support\Api\CamposDeAlvo;
use App\Support\Api\PrecoBuscaNacional;
use App\Support\Api\RespostaApi;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * `POST /v1/orcamento/busca-processual-nacional` — preço e disponibilidade SEM executar e sem cobrar
 * (§3.1 do padrão). Usa a MESMA matriz e o MESMO {@see PrecoBuscaNacional} do aceite: orçamento que
 * não bate com a fatura é pior que não orçar. Não reserva cota; o aceite recota.
 */
class OrcamentoBuscaProcessualNacionalController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly AplicabilidadeMatriz $matriz,
        private readonly ReaproveitamentoBuscaNacional $reaproveitamento,
        private readonly ResolvedorAlvoApi $resolvedor,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var EspecificacaoBuscaProcessualNacional $spec */
        $spec = $this->catalogo->porSlug(EspecificacaoBuscaProcessualNacional::SLUG);
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();

        if ($spec === null || ! $this->catalogo->abertaPara($spec, $conta)) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', [
                'A busca processual nacional está publicada no catálogo, mas ainda não tem endpoint de consulta.',
            ], $request);
        }

        $validado = $request->validate([
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'nome' => ['nullable', 'string', 'max:200'],
            'nova_busca' => ['sometimes', 'boolean'],
        ]);

        $documento = Documento::normalizar((string) $validado['cpf_cnpj']) ?? '';
        $tipoPessoa = strlen($documento) === 14 ? 'PJ' : 'PF';
        if (! ($tipoPessoa === 'PJ' ? Cnpj::valido($documento) : Cpf::valido($documento))) {
            return RespostaApi::erroTransporte(422, 'Documento inválido.', [
                'O `cpf_cnpj` precisa ser um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ], $request);
        }

        $dono = User::find((int) $conta->owner_user_id);
        $alvo = array_merge(
            ['tipo' => 'orcamento', 'id' => 0, 'documento' => $documento, 'tipo_pessoa' => $tipoPessoa],
            CamposDeAlvo::daRequisicao($request, $spec),
            ['user_id' => (int) ($dono?->id ?? 0), 'canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API],
        );
        // O aceite usa o nome do cadastro do documento; o orçamento tem de usar o mesmo, senão
        // tribunal que exige nome aparece num e não no outro.
        if ($dono !== null) {
            $alvo = $this->resolvedor->comNomeDoCadastro($alvo, $this->resolvedor->alvoExistente($dono, $documento)['nome'] ?? null);
        }
        $matriz = $this->matriz->montar($spec->fontesPara($tipoPessoa, (int) ($dono?->id ?? 0)), [$alvo], Modo::EXECUCAO);
        $fontes = $matriz->fontesDe($alvo);
        $disponivel = $dono !== null && $fontes !== [];

        $recente = $disponivel && ! (bool) ($validado['nova_busca'] ?? false)
            ? $this->reaproveitamento->recente($dono, $documento, $fontes) : null;

        [$total, $motivo, $coberta] = match (true) {
            ! $disponivel => [null, null, false],
            $recente !== null && $this->reaproveitamento->emAndamento($recente) => [0.0, 'em_andamento', false],
            // Mesmo critério do aceite (20/11/2026): guardada com falha vira complemento, que cobra a
            // parte dos tribunais que falharam (piso no preço do guardado).
            $recente !== null && ($complemento = $this->reaproveitamento->complemento($recente, $fontes)) !== null => [$complemento['preco'], 'complemento', false],
            $recente !== null => [PrecoBuscaNacional::reaproveitado(), 'reaproveitado', false],
            default => (function () use ($dono, $fontes) {
                $cotado = PrecoBuscaNacional::cotar($dono, $fontes);

                return [$cotado['total'], $cotado['motivo'], $cotado['coberta']];
            })(),
        };

        return RespostaApi::sucessoSemCobranca([[
            'consulta' => [
                'slug' => $spec->slug(), 'nome' => $spec->nome(), 'estado' => $spec->estado(),
                'metodo' => $spec->metodo(), 'caminho' => $spec->caminho(), 'versao' => $spec->versao(),
            ],
            'alvo' => ['documento' => '***'.substr($documento, -4), 'tipo_pessoa' => $tipoPessoa],
            'disponivel' => $disponivel,
            'motivo' => $disponivel ? null : 'Nenhum tribunal da busca nacional atende este documento agora.',
            'tribunais_previstos' => count($fontes),
            // Pesquisas ≠ tribunais (20/11/2026): o TJBA são seis pesquisas e um tribunal.
            'tribunais_distintos' => app(\App\Services\Api\BuscaNacional\ProjecaoBuscaNacional::class)->tribunaisDistintos($fontes),
            'reaproveitado' => $recente !== null,
            'preco' => ['total' => $total, 'moeda' => 'BRL', 'motivo' => $motivo],
            'cota' => $disponivel ? ['coberta' => $coberta, 'reservada' => false] : null,
            'limites' => $spec->limites(),
        ]], $request);
    }
}
