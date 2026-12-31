<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que informa endereços geocodificáveis. O comprovante de fonte comercial omite fotos.
 *
 * 🔴 **A imagem não é ilustração — é filtro de diligência.** Numa execução, o endereço é o que
 * separa "sei quem é" de "sei onde citar", e ele é a informação que mais apodrece: base agregada
 * privada não declara desde quando conhece aquele vínculo. Satélite de terreno baldio diz que o
 * endereço envelheceu ANTES de o escritório pagar um oficial de justiça para ir até lá; a fachada
 * diz se é casa, prédio ou galpão, o que muda quem pode receber a citação. É a diferença entre
 * gastar a diligência e economizá-la.
 *
 * ⚠️ **E é exatamente por isso que a legenda importa.** A imagem prova como É o imóvel daquele
 * endereço na data da captura, e nada além: não prova residência, posse nem vínculo do consultado
 * com o local. Sem a ressalva, uma foto de porta ao lado de um nome, dentro de um PDF carimbado,
 * é lida por quem recebe como "a plataforma afirma que ele mora aqui". A legenda vive na blade
 * (`reports/consulta-lote/_localizacoes`) e acompanha as imagens.
 *
 * Custo por endereço: satélite US$ 0,002 + fachada US$ 0,007, sob o teto de `ConsumoMapasService`
 * que já freia o canvas. Teto batido, o comprovante sai sem a seção — nunca sem o comprovante.
 */
interface FonteComprovanteLocalizavel
{
    /**
     * Endereços do bloco que merecem imagem, do mais relevante para o menos.
     *
     * Cada item é o mapa de partes (`logradouro`, `numero`, `bairro`, `municipio`, `uf`, `cep`) ou
     * a linha de endereço como texto — `EnderecoTexto` traduz as duas formas, que é o que permite
     * a ficha investigativa (linhas de texto) e a busca por telefone (campos separados) usarem o
     * mesmo caminho.
     *
     * 🔴 A ORDEM é da fonte, e o consumidor corta pelo teto. Uma ficha com nove endereços
     * conhecidos não vira nove pares de imagem: o custo é por endereço e o PDF é para ser lido.
     * Quem devolve primeiro o endereço mais recente/principal decide o que sobrevive ao corte.
     *
     * @param  array<string,mixed>  $bloco
     * @return list<array<string,mixed>|string>
     */
    public function enderecosComprovante(array $bloco): array;
}
