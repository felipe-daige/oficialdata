<?php

namespace App\Services\Leiloes;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use RuntimeException;

final class TextoLeilao
{
    private DOMXPath $xpath;

    public function __construct(string $html)
    {
        $dom = new DOMDocument;
        $html = preg_replace('~<br\s*/?>~i', ' ', $html);
        if (trim($html) === '' || ! $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('HTML inválido.');
        }
        $this->xpath = new DOMXPath($dom);
    }

    public function nos(string $caminho, ?DOMNode $contexto = null): DOMNodeList
    {
        return $this->xpath->query($caminho, $contexto);
    }

    public function texto(string $caminho, ?DOMNode $contexto = null): string
    {
        $no = $this->nos($caminho, $contexto)->item(0);

        return self::limpar($no?->textContent ?? '');
    }

    /** @return list<string> Endereços das fotos do próprio lote, na ordem do anúncio. Só o endereço: a imagem não é copiada. */
    public function fotos(string $padrao): array
    {
        $fotos = [];
        foreach ($this->nos('//img/@src') as $src) {
            if (preg_match($padrao, $src->nodeValue)) {
                $fotos[$src->nodeValue] = true;
            }
        }

        return array_slice(array_keys($fotos), 0, 10);
    }

    public static function limpar(string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', $texto));
    }

    public static function valor(string $texto): ?float
    {
        if (! preg_match('/R\$\s*([\d.]+,\d{2})\b/u', $texto, $m)) {
            return null;
        }

        return self::decimal($m[1]) ?: null;
    }

    private static function decimal(string $numero): float
    {
        return (float) str_replace(['.', ','], ['', '.'], $numero);
    }

    public static function praca(int $ordem, string $quando, string $preco): array
    {
        $valor = self::valor($preco);
        if (! $valor || ! preg_match('~\b(\d{2}/\d{2}/(?:\d{4}|\d{2}))\s+(?:às\s+)?(\d{1,2})[:h](\d{2})\b~iu', $quando, $m)) {
            throw new RuntimeException('Praça sem data ou lance válido.');
        }

        $formato = strlen($m[1]) === 8 ? '!d/m/y H:i' : '!d/m/Y H:i';
        $instante = DateTimeImmutable::createFromFormat($formato, "{$m[1]} {$m[2]}:{$m[3]}", new DateTimeZone('America/Sao_Paulo'));
        if (! $instante || DateTimeImmutable::getLastErrors()) {
            throw new RuntimeException('Data inválida no anúncio.');
        }

        return ['ordem' => $ordem, 'data' => $instante->format(DATE_ATOM), 'valor' => $valor];
    }

    public static function encerrado(string $estado): bool
    {
        return (bool) preg_match('/\b(?:encerrad[oa]|suspens[oa]|cancelad[oa]|arrematad[oa]|vendid[oa]|retirad[oa]|sustad[oa]|closed|finished|suspended|sold|canceled|imóvel à venda|valor de referência)\b/iu', $estado);
    }

    public static function endereco(string $local, ?string $bairro = null): ?array
    {
        if (! preg_match('~,\s*São Paulo\s*[,/-]\s*SP$~iu', $local)) {
            if (preg_match('~,\s*[^,]+\s*[,/-]\s*[A-Z]{2}$~u', $local)) {
                return null;
            }

            throw new RuntimeException('Localização ausente ou inválida.');
        }
        $partes = array_map('trim', explode(',', preg_replace('~,\s*São Paulo\s*[,/-]\s*SP$~iu', '', $local)));
        $logradouro = array_shift($partes);
        $bairro ??= array_pop($partes);
        if (! $bairro || ! $logradouro || ! $partes) {
            throw new RuntimeException('Endereço incompleto.');
        }
        $numero = array_shift($partes);
        $complemento = null;
        if (preg_match('/^(?:n[º°.]?\s*)?(\d+[a-z]?|s\/n)\b(.*)$/iu', $numero, $m)) {
            $numero = $m[1];
            $resto = trim($m[2], ' -');
            if ($resto !== '') {
                array_unshift($partes, $resto);
            }
        } else {
            $numero = null;
        }
        // Apenas componentes de endereço, sem texto livre da descrição ou do edital.
        if (preg_match('/^(?:ap(?:to|artamento)?|unid(?:ade)?|casa|sala|bloco|vaga|loja|conjunto)\.?\s*(?:n[º°]?\s*)?[\w-]+(?:\s*,\s*bloco\s+[\w-]+)?\b/iu', implode(', ', $partes), $m)) {
            $complemento = $m[0];
        }

        return compact('logradouro', 'numero', 'complemento', 'bairro');
    }

    public static function tipo(string $titulo): string
    {
        return match (true) {
            (bool) preg_match('/\b(?:apartamento|apto|cobertura|flat|kitnet|studio|estúdio|quitinete)s?\b/iu', $titulo) => 'apartamento',
            (bool) preg_match('/\b(?:casa|sobrado)s?\b/iu', $titulo) => 'casa',
            (bool) preg_match('/\b(?:vaga|box|garagem)\b/iu', $titulo) && ! preg_match('/\b(?:comercial|sala|loja|escritório|galpão|prédio)\b/iu', $titulo) => 'vaga',
            (bool) preg_match('/\b(?:comercia(?:l|is)|salas?|lojas?|escritórios?|galp(?:ão|ões)|industria(?:l|is)|prédios?(?! residencia)|posto de combustível|hotel|hotéis)\b/iu', $titulo) => 'comercial',
            (bool) preg_match('/\b(?:terreno|lote|gleba)\b/iu', $titulo) => 'terreno',
            default => 'outro',
        };
    }

    public static function fatos(string $titulo, string $descricao, string $bairro, string $observacoes = ''): array
    {
        $tipo = self::tipo($titulo);
        $rotulo = ['apartamento' => 'Apartamento', 'casa' => 'Casa', 'vaga' => 'Vaga de garagem',
            'comercial' => 'Imóvel comercial', 'terreno' => 'Terreno', 'outro' => 'Imóvel'][$tipo];
        // A metragem do título é a que o anúncio dá como principal. Cobre a ficha que só descreve o terreno.
        $anunciada = preg_match('/\b(\d+(?:\.\d{3})*(?:,\d+)?)\s*m[²2]/u', $titulo, $m) ? self::decimal($m[1]) : null;
        $ocupacao = null;
        if (preg_match('/\b(desocupado|ocupado)\b/iu', $descricao, $m)) {
            $ocupacao = mb_strtolower($m[1]);
        }

        preg_match('/\b(?:CEP\s*[:.-]?\s*|São Paulo\s*[-,\/]\s*SP\s*[,.-]?\s*)(\d{5})-?(\d{3})\b/iu', $descricao, $cep);

        return [
            'tipo' => $tipo,
            'titulo' => $rotulo.' em '.$bairro,
            'cep' => $cep ? $cep[1].$cep[2] : null,
            'contribuinte' => self::contribuinte($descricao),
            'area_privativa' => self::area($descricao, 'privativa|útil|exclusiva')
                ?? ($tipo === 'apartamento' ? null : self::area($descricao, 'construída')) ?? ($tipo === 'terreno' ? null : $anunciada),
            'area_total' => self::area($descricao, 'total') ?? ($tipo === 'apartamento' ? self::area($descricao, 'construída') : null),
            'area_terreno' => self::area($descricao, '(?:d[eo] )?terreno') ?? ($tipo === 'terreno' ? $anunciada : null),
            'ocupacao' => $ocupacao,
            'alertas' => self::alertas($titulo, $descricao, $observacoes),
        ];
    }

    private static function contribuinte(string $texto): ?string
    {
        // No padrão "Inscrição da Prefeitura: .../Contribuinte: ...", só a primeira é SQL.
        $rotulo = '(?:inscrição (?:da prefeitura|municipal)|cadastro municipal|(?<!/)contribuinte(?: municipal)?|SQL|IPTU)';
        $sql = '(\d{3}\.\d{3}\.\d{4}(?:[-.]?\d)?|\d{10,11})';
        preg_match_all("~\b{$rotulo}\s*(?:n[º°o.]?s?)?\s*[:.-]?\s*{$sql}(?!\d|-\d)(?=(.{0,24}))~iu", $texto, $achados, PREG_SET_ORDER);
        $candidatos = [];
        foreach ($achados as [, $numero, $sufixo]) {
            if (preg_match('/^\s*[-(,]?\s*(?:em )?(?:área maior|maior área|(?:e )?\d{3}\.\d{3}\.)/iu', $sufixo)) {
                continue;
            }
            $candidatos[] = preg_replace('/\D/', '', $numero);
        }

        if (! $candidatos) {
            return null;
        }
        // A Zuk repete o SQL sem o dígito no bloco da matrícula.
        $comDigito = array_filter($candidatos, fn ($numero) => strlen($numero) === 11);
        $sql = $comDigito ? reset($comDigito) : $candidatos[0];
        foreach ($candidatos as $candidato) {
            if (! str_starts_with($sql, $candidato)) {
                return null;
            }
        }

        return $sql;
    }

    private static function area(string $texto, string $tipo): ?float
    {
        $medida = '(\d+(?:\.\d{3})*(?:,\d+)?)\s*(?:m[²2]|metros quadrados|m(?=[.,]))\b';
        $rotulo = "áreas?,? (?:real |total |de uso )?(?:{$tipo})";
        $qualificadores = '(?: (?:real|total|construída|coberta edificada|ou privativa))?';
        if (preg_match("~{$rotulo}{$qualificadores}(?: de|:| com)?\s*{$medida}~iu", $texto, $m)) {
            return self::decimal($m[1]);
        }
        if (preg_match("~{$medida} de {$rotulo}\b~iu", $texto, $m)) {
            return self::decimal($m[1]);
        }

        return null;
    }

    private static function alertas(string $titulo, string $descricao, string $observacoes): array
    {
        // A cota no terreno é acessória. Só sinalizar a fração ofertada no próprio lote.
        $objeto = $titulo.' '.mb_substr($descricao, 0, 160);
        $tudo = $titulo.' '.$descricao.' '.$observacoes;
        $alertas = [];
        $fracao = '(?:parte|fração|quota) ideal';
        $percentual = '\d+(?:[,.]\d+)?\s*%';
        $bem = '(?:imóvel|apartamento|casa|sala|vaga|nua[- ]propriedade)';
        // No título, fração é sempre o que está à venda.
        if (preg_match("~{$fracao}~iu", $titulo)
            || preg_match("~{$fracao} (?:de )?{$percentual}(?! (?:no|do|sobre o) (?:terreno|solo|condomínio|valor))~iu", $objeto)
            || preg_match("~(?:{$percentual}|{$fracao}) (?:d[ao]|sobre [ao]) {$bem}\b~iu", $objeto)
            || preg_match('~\bmetade ideal d[aoe]~iu', $tudo)
            || preg_match("~(?:leilão|venda|alienação|arrematação) (?:d[ao] |de |apenas )?{$fracao}\b(?! do terreno)~iu", $tudo)) {
            $alertas[] = 'parte_ideal';
        }
        if (preg_match('~\bnua[- ]propriedade\b~iu', $tudo)) {
            $alertas[] = 'nua_propriedade';
        }
        // Usufruto já cancelado ou extinto não pesa sobre quem arremata.
        if (preg_match('~\busufruto\b(?!.{0,60}\b(?:cancelad|extint))(?<!cancelamento do usufruto)(?<!extinção do usufruto)~iu', $tudo)) {
            $alertas[] = 'usufruto';
        }
        // "Direitos do fiduciante", "do promissário comprador": quem arremata assume o contrato, não a casa quitada.
        if (preg_match('~\bdireitos (?:aquisitivos )?d[aoe]s? (?:devedor\w* )?(?:fiduciante|promi[st]\w+|compromiss\w+)~iu', $objeto)
            || preg_match('~\bdireitos (?:sobre|aquisitivos|possessórios|que .{0,45}possui sobre)\b~iu', $titulo)
            || preg_match('~^(?:lote [\d.]+[: -]+)?(?:os )?direitos (?:sobre|aquisitivos|possessórios|que .{0,45}possui sobre)\b~iu', $descricao)
            || preg_match('~(?:penhorados? os|leilão dos|venda dos|venda de|alienação dos) direitos (?:aquisitivos|sobre|possessórios)~iu', $descricao)) {
            $alertas[] = 'direitos';
        }
        if (preg_match('~(?:somente|apenas|exclusiv[oa](?:mente)?|restrit[oa]) (?:aos? |para (?:os )?|os )?condôminos|condôminos (?:do (?:prédio|edifício|condomínio) )?poderão (?:arrematar|participar)~iu', $tudo)) {
            $alertas[] = 'so_condominos';
        }
        // Habitação popular tem teto de renda para comprar. A ressalva genérica dos editais do Itaú cita HIS em todo anúncio.
        $proprio = preg_replace('~programa habitacional destinad[oa] à promoção[^.]*~iu', '', $tudo);
        if (preg_match('~\b(?:enquadrad|classificad|caracterizad|averbad)[oa]s?\b.{0,60}(?:interesse social|mercado popular|\b(?-i:HIS|HMP)\b)~iu', $proprio)
            || preg_match('~\b(?:HIS|HMP)[- ]?[12]\b~u', $proprio)
            || preg_match('~\bfamílias? com renda\b|\brenda familiar (?:mensal )?(?:de até|máxima|limitada|entre)\b~iu', $proprio)) {
            $alertas[] = 'limite_renda';
        }

        return $alertas;
    }
}
