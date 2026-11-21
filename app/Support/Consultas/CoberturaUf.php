<?php

namespace App\Support\Consultas;

use App\Services\Consultas\Contracts\FonteCoberturaUf;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\Uf;

/**
 * Cobertura por estado de uma fonte — o que o mapa do Brasil no card pinta.
 *
 * Existe porque "Disponível" é uma palavra só para 27 respostas diferentes, e cada família de
 * fonte guarda a sua verdade em um lugar: a própria sabe por código, a revenda por config do
 * plano contratado, a processual pelo segmento CNJ que atende. Esta classe é a tradução ÚNICA
 * dessas três formas para o mesmo vocabulário — sem ela, cada tela inventaria a sua contagem.
 *
 * 🔴 Nunca inventa cobertura. Fonte que não sabe responder devolve `null`, e o card simplesmente
 * não ganha o botão do mapa. Pintar 27 estados de verde por falta de dado é a pior saída: promete
 * o país inteiro numa fonte que atende um estado.
 */
final class CoberturaUf
{
    /** @var array<string, array<string, array{estado: string, nota: ?string}>|null> */
    private static array $memo = [];

    /**
     * UF => `['estado' => disponivel|homologacao|indisponivel, 'nota' => ?string]`, ou `null`
     * quando a fonte não tem recorte por estado.
     *
     * @return array<string, array{estado: string, nota: ?string}>|null
     */
    public static function de(string $chave): ?array
    {
        return self::$memo[$chave] ??= self::resolver($chave);
    }

    /** Quantos estados em cada faixa — o rótulo do botão sai daqui, não de uma contagem à parte. */
    public static function resumo(string $chave): ?array
    {
        $mapa = self::de($chave);
        if ($mapa === null) {
            return null;
        }
        $conta = fn (string $estado) => count(array_filter($mapa, fn ($l) => $l['estado'] === $estado));

        return [
            'disponivel' => $conta(FonteCoberturaUf::DISPONIVEL),
            'homologacao' => $conta(FonteCoberturaUf::HOMOLOGACAO),
            'indisponivel' => $conta(FonteCoberturaUf::INDISPONIVEL),
        ];
    }

    /** Memo por processo; o teste que troca config precisa zerar. */
    public static function esquecer(): void
    {
        self::$memo = [];
    }

    private static function resolver(string $chave): ?array
    {
        $fonte = app(FonteRegistry::class)->get($chave);

        // 1. A fonte sabe responder por si. É o caminho preferido: a tabela que ela usa para
        //    executar é a mesma que ela publica aqui.
        if ($fonte instanceof FonteCoberturaUf) {
            return self::completar($fonte->coberturaPorUf());
        }

        // 2. Revenda por UF: a cobertura é a do PLANO contratado no provedor, que mora em config e
        //    muda por ENV sem deploy. UF que exige login gov.br só conta como disponível com a
        //    credencial de sistema no lugar — senão a chamada queima um 606 faturado.
        if (in_array($chave, ['cnd_estadual', 'sintegra'], true)) {
            return self::completar(self::doProvedor($chave));
        }

        // 3. Processual: quem define o alcance é o segmento CNJ que a fonte atende. TRT e TSE
        //    devolvem lista vazia hoje (`TribunalCnj::ufs`), e fonte sem UF nenhuma não ganha mapa.
        if ($fonte instanceof FonteProcessual) {
            $ufs = [];
            foreach ($fonte->tribunaisAtendidos() as $segmento) {
                $ufs = array_merge($ufs, TribunalCnj::ufs((string) $segmento));
            }
            $ufs = array_values(array_unique($ufs));

            return $ufs === [] ? null : self::completar(array_fill_keys(
                $ufs, ['estado' => FonteCoberturaUf::DISPONIVEL, 'nota' => null],
            ));
        }

        return null;
    }

    /** @return array<string, array{estado: string, nota: ?string}> */
    private static function doProvedor(string $chave): array
    {
        $cobertas = $chave === 'sintegra'
            ? Uf::TODAS  // `sintegra/unificada` é um endpoint só, nacional.
            : array_map([Uf::class, 'normalizar'], (array) config('consultas.cnd_estadual.ufs_cobertas', []));
        $govbr = array_map([Uf::class, 'normalizar'], (array) config("consultas.{$chave}.ufs_govbr", []));
        $temCredencial = filled(config('consultas.govbr.login_cpf')) && filled(config('consultas.govbr.login_senha'));

        $mapa = [];
        foreach (Uf::TODAS as $uf) {
            if (! in_array($uf, $cobertas, true)) {
                $mapa[$uf] = ['estado' => FonteCoberturaUf::INDISPONIVEL, 'nota' => 'Fora da cobertura contratada no provedor.'];

                continue;
            }
            $mapa[$uf] = in_array($uf, $govbr, true) && ! $temCredencial
                ? ['estado' => FonteCoberturaUf::HOMOLOGACAO, 'nota' => 'O portal exige login gov.br e não há credencial de sistema agora.']
                : ['estado' => FonteCoberturaUf::DISPONIVEL, 'nota' => null];
        }

        return $mapa;
    }

    /**
     * As 27 linhas, sempre, na ordem do `Uf::TODAS`.
     *
     * O contrato deixa a fonte declarar só o que atende; o mapa precisa pintar o Brasil inteiro, e
     * um estado ausente é um estado NÃO coberto — não um buraco a renderizar sem cor.
     *
     * @param  array<string, array{estado?: string, nota?: ?string}>  $declarado
     * @return array<string, array{estado: string, nota: ?string}>
     */
    private static function completar(array $declarado): array
    {
        $mapa = [];
        foreach (Uf::TODAS as $uf) {
            $linha = $declarado[$uf] ?? null;
            $mapa[$uf] = [
                'estado' => $linha['estado'] ?? FonteCoberturaUf::INDISPONIVEL,
                'nota' => $linha['nota'] ?? null,
            ];
        }

        return $mapa;
    }
}
