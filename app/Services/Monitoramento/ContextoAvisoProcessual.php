<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Models\ProcessoAvisoEntrega;
use App\Models\ProcessoMovimentacao;
use App\Support\Monitoramento\PolosDoCabecalho;
use App\Support\Monitoramento\TextoProcessual;
use App\Support\Monitoramento\TribunalCnj;

/** Texto externo curto; a ficha autenticada conserva o teor e a cobertura completos. */
class ContextoAvisoProcessual
{
    public function de(ProcessoAvisoEntrega $entrega): array
    {
        $entrega->loadMissing('evento.processo.cliente');
        $evento = $entrega->evento;
        $processo = $evento->processo;
        $origem = $evento->origem_tipo === 'movimentacao'
            ? ProcessoMovimentacao::find($evento->origem_id)
            : ProcessoAlteracao::find($evento->origem_id);
        $texto = $evento->origem_tipo === 'movimentacao'
            ? ($origem?->rotulo ?: 'Movimentação do tribunal')
            : ($origem?->rotulo() ?: 'Dados do processo alterados');

        return [
            'cliente' => $processo->cliente?->nome ?: $processo->cliente?->razao_social ?: 'Sem cliente vinculado',
            'numero' => $processo->numero_formatado ?: $processo->numero_cnj,
            'categoria' => CategoriaAvisoProcessual::ROTULOS[$evento->categoria] ?? 'Novidade',
            // Rótulo vem normalizado em minúsculas; a mensagem externa abre com maiúscula.
            'ato' => mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1, 119),
            'data' => $evento->origem_tipo === 'movimentacao' && $origem?->data
                ? $origem->data->format('d/m/Y') : 'data do ato não informada',
            'detectado' => $evento->detectado_em?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            // `processos.tribunal` guarda o segmento CNJ (`8.13`), não a sigla.
            'origem' => $processo->tribunal
                ? \App\Support\Monitoramento\TribunalCnj::sigla($processo->tribunal) : 'tribunal não informado',
            'url' => url('/app/processos/'.$processo->id),
            // Campos da mensagem de WhatsApp ({@see \App\Support\Monitoramento\MensagemWhatsappProcessual}).
            'tipo' => $evento->origem_tipo === 'movimentacao' ? 'movimentacao' : 'alteracao',
            'categoria_chave' => $evento->categoria,
            'tem_cliente' => $processo->cliente !== null,
            'data_ato' => $evento->origem_tipo === 'movimentacao' ? $origem?->data?->format('d/m/Y') : null,
            // Texto como o tribunal publicou (o rótulo é normalizado em minúsculas e perde siglas).
            'ato_completo' => $this->atoCompleto($evento->origem_tipo === 'movimentacao' ? ($origem?->texto ?: $texto) : $texto),
            'classe' => TextoProcessual::classe($processo->classe) ?: null,
            'partes' => $this->partes($processo),
            'local' => $this->local($processo),
        ];
    }

    private function atoCompleto(string $texto): string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
        $texto = mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);

        return mb_strlen($texto) > 300 ? rtrim(mb_substr($texto, 0, 297)).'...' : $texto;
    }

    /** @return list<array{rotulo:string,nome:string}>|null um item por polo; null sem polos legíveis */
    private function partes(Processo $processo): ?array
    {
        $colunas = PolosDoCabecalho::de(app(PolosProcesso::class)->legiveis($processo))['colunas'];
        $lados = [];
        foreach ($colunas as $coluna) {
            $nome = TextoProcessual::nome($coluna['nome']);
            if ($nome === '') {
                continue;
            }
            $nome = mb_strlen($nome) > 70 ? rtrim(mb_substr($nome, 0, 67)).'...' : $nome;
            $lados[] = ['rotulo' => mb_strtoupper(mb_substr($coluna['rotulo'], 0, 1)).mb_substr($coluna['rotulo'], 1),
                'nome' => $nome.($coluna['outros'] > 0 ? ' e mais '.$coluna['outros'] : '')];
        }

        return $lados === [] ? null : $lados;
    }

    private function local(Processo $processo): ?string
    {
        $sigla = $processo->tribunal ? TribunalCnj::sigla($processo->tribunal) : null;
        $pedacos = array_filter([
            TextoProcessual::vara($processo->vara, $processo->foro),
            TextoProcessual::comarca($processo->foro),
            $sigla,
        ]);

        return $pedacos === [] ? null : implode(' · ', array_unique($pedacos));
    }
}
