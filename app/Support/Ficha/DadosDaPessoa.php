<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Services\Api\DocumentosPessoaApi;
use App\Support\Documento;
use App\Support\Reports\LaudoPessoa;
use Illuminate\Support\Collection;

/** Dados complementares permanecem exclusivamente no pedido até a retenção. */
final class DadosDaPessoa
{
    private const CONTATOS = [DocumentosPessoaApi::ENDERECO, DocumentosPessoaApi::CONTATOS, DocumentosPessoaApi::COMPLETO];

    public static function alvo(FichaPedido $pedido, int $posicao): ?array
    {
        if ($pedido->produto === 'documento-empresas-socio') {
            $dados = data_get($pedido->dados, 'motor.resultado.empresas');
            $empresa = array_merge($dados['ativas'] ?? [], $dados['encerradas'] ?? [])[$posicao] ?? null;
            $cnpj = Documento::normalizar($empresa['cnpj'] ?? '');

            return Documento::ehCnpj($cnpj) && Documento::valido($cnpj) && filled($empresa['razao_social'] ?? null)
                ? [$cnpj, $empresa['razao_social'], null] : null;
        }
        if ($pedido->produto !== 'documento-cpf-pelo-nome') {
            return null;
        }
        $item = data_get($pedido->dados, "motor.resultado.candidatos.lista.$posicao");
        $cpf = Documento::normalizar($item['cpf'] ?? '');
        if (! Documento::ehCpf($cpf) || ! Documento::valido($cpf) || blank($item['nome'] ?? null)) {
            return null;
        }
        $data = $item['nascimento'] ?? '';
        $nascimento = null;
        foreach (['d/m/Y', 'Y-m-d'] as $formato) {
            $dia = \DateTimeImmutable::createFromFormat('!'.$formato, $data);
            if ($dia && $dia->format($formato) === $data && $dia->format('Y') >= 1900 && $dia->format('Y-m-d') < now(AreaFicha::FUSO)->toDateString()) {
                $nascimento = $dia->format('Y-m-d');
                break;
            }
        }

        return [$cpf, trim($item['nome']), $nascimento];
    }

    public static function criar(FichaPedido $pedido, int $posicao): ?string
    {
        return self::alvo($pedido, $posicao) ? MarcaFicha::url('/app/pessoas/pedido/'.$pedido->token.'/'.$posicao) : null;
    }

    public static function empresas(FichaPedido $pedido, array $dados): array
    {
        $laudo = LaudoPessoa::empresas($dados);
        $laudo['base'] = $laudo['onde'];
        $dono = auth()->user()?->accountOwner()?->id;
        foreach ($laudo['empresas'] as $i => $empresa) {
            $laudo['empresas'][$i]['criar'] = $dono && $dono === $pedido->user_id ? self::criar($pedido, $i) : null;
        }

        return $laudo;
    }

    /** Só as aparições que alimentam os cinco temas e o selo. */
    public static function paraResumo(Collection $aparicoes): Collection
    {
        return $aparicoes->reject(fn ($a) => in_array($a->pedido?->produto, array_map(fn ($slug) => DocumentosFicha::PREFIXO.$slug, [...self::CONTATOS, DocumentosPessoaApi::EMPRESAS]), true));
    }

    public static function blocos(FichaPessoa $pessoa): array
    {
        $blocos = [];
        foreach (['Contatos e endereços' => self::CONTATOS, 'Empresas' => [DocumentosPessoaApi::EMPRESAS]] as $titulo => $slugs) {
            $ofertas = $resultados = [];
            foreach ($slugs as $slug) {
                $doc = DocumentosFicha::buscar($slug);
                if (! DocumentosFicha::vende($doc)) {
                    continue;
                }
                $precos = array_filter(array_column(DocumentosFicha::precosPessoa($slug), $pessoa->tipo), 'is_numeric');
                if ($precos) {
                    $ofertas[] = ['nome' => $doc['nome'], 'preco' => AreaFicha::brl(min($precos)),
                        'url' => MarcaFicha::url('/app/certidoes/'.$slug.'/pedir?pessoa='.$pessoa->id)];
                }
            }
            foreach ($pessoa->aparicoes->pluck('pedido')->filter()->unique('id') as $pedido) {
                if ($pedido->user_id !== $pessoa->user_id || ! in_array($pedido->produto, array_map(fn ($s) => DocumentosFicha::PREFIXO.$s, $slugs), true)) {
                    continue;
                }
                $vivo = $pedido->status === FichaPedido::EM_PRODUCAO;
                $societaria = $pedido->produto === 'documento-empresas-socio';
                $dados = data_get($pedido->dados, $societaria ? 'motor.resultado.empresas' : 'motor.resultado.endereco');
                if (! $vivo && ($pedido->status !== FichaPedido::PRONTO || ! is_array($dados) || ! $dados)) {
                    continue;
                }
                $resultados[] = ['url' => $pedido->naArea(), 'nome' => DocumentosFicha::doProduto($pedido->produto)['nome'],
                    'data' => ($pedido->pago_em ?? $pedido->created_at)->timezone(AreaFicha::FUSO)->format('d/m/Y'),
                    'laudo' => $vivo ? null : ($societaria ? self::empresas($pedido, $dados) : LaudoPessoa::endereco($dados, $pessoa->tipo === 'PJ'))];
            }
            if ($ofertas || $resultados) {
                $blocos[] = compact('titulo', 'ofertas', 'resultados');
            }
        }

        return $blocos;
    }
}
