<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use Illuminate\Support\Arr;

final class MatriculaCliente
{
    public static function disponivel(FichaPedido $pedido): bool
    {
        return in_array($pedido->produto, ['documento-leitura-matricula', 'documento-matricula'], true)
            && $pedido->status === FichaPedido::PRONTO
            && data_get($pedido->dados, 'motor.leitura.estado') === 'concluida'
            && is_array(data_get($pedido->dados, 'motor.leitura.atos'));
    }

    public static function url(FichaPedido $pedido): ?string
    {
        $token = $pedido->dados['cliente']['token'] ?? null;

        return $token ? MarcaFicha::url('/ver/'.$token) : null;
    }

    public static function pagina(FichaPedido $pedido): array
    {
        $cliente = $pedido->dados['cliente'];
        $m = MatriculaExplicada::de($pedido, false, publica: true);
        $publico = Arr::only($m, ['titulo', 'placa', 'maquete', 'como', 'risco', 'quem', 'divida', 'data', 'venceu']);
        $publico['aviso'] = $m['aviso'] ? Arr::only($m['aviso'], ['titulo', 'texto']) : null;
        $publico['campos'] = array_map(fn ($c) => Arr::only($c, ['rotulo', 'valor']), $m['campos']);
        $publico['perguntas'] = array_map(fn ($p) => Arr::only($p, ['texto', 'dica']), $m['perguntas']);
        $publico['historico'] = array_map(fn ($d) => Arr::only($d, ['nome', 'periodo', 'valor', 'rotulo', 'barra']) + [
            'atos' => array_map(fn ($a) => Arr::only($a, ['codigo', 'data', 'trecho', 'frase', 'etiqueta', 'explica']), $d['atos']),
        ], $m['historico']);

        // Trechos do cartório e campos livres também podem conter identificadores.
        $pagina = ['nome' => $cliente['nome'], 'tela' => ['dados' => ['matricula' => $publico]]];
        array_walk_recursive($pagina, function (&$texto) use ($pedido) {
            if (is_string($texto)) {
                $texto = str_ireplace([$pedido->token, $pedido->codigo()], '', $texto);
                $texto = preg_replace([
                    '~https?://\S+|\S+@\S+|\b(?:CPF|CNPJ)\b~iu',
                    '~\b[a-z0-9]{2}[.\s]*[a-z0-9]{3}[.\s]*[a-z0-9]{3}[/\s]*[a-z0-9]{4}[-\s]*\d{2}\b~iu',
                    '~(?<!\d)\d{3}[.\s]*\d{3}[.\s]*\d{3}[-\s]*\d{2}(?!\d)~u',
                ], '[oculto]', $texto);
            }
        });

        return $pagina + ['contato' => 'https://wa.me/55'.$cliente['whatsapp']];
    }
}
