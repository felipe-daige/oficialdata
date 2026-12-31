<?php

namespace App\Services\Investigacao;

use App\Support\Estudio\FamiliaEstudio;
use App\Support\NomeFonte;
use Illuminate\Support\Str;

/**
 * O selo único de resultado: estado, número em destaque, palavra e ícone. Lê a linha de AchadoEstudio.
 * O desenho mora em `seloResultado` (public/js/estudio-identidade.js), com os mesmos estados e ícones.
 */
final class SeloResultado
{
    /** @return array{estado: string, numero: ?string, texto: string, icone: string} */
    public static function daFonte(array $achado): array
    {
        if (! $achado['achou']) {
            return self::montar('ok', 'Nada Consta', 'check');
        }
        $chave = $achado['chave'];
        $n = is_numeric($achado['total'] ?? null) && $achado['total'] > 0 ? (int) $achado['total'] : null;
        $familia = FamiliaEstudio::daFonte($chave) ?? $chave;

        return match (true) {
            $familia === 'certidoes' => self::pendente($achado)
                ? self::montar('at', 'Certidão com Pendência', 'olho') : self::montar('ok', 'Certidão em Dia', 'check'),
            $chave === 'cadastro_pf' => self::montar(preg_match('/regular/iu', (string) $achado['resumo'])
                && ! preg_match('/irregular/iu', (string) $achado['resumo']) ? 'ok' : 'at', self::cpf($achado), null),
            CreditoEstudio::ehFonte($chave) && ($achado['valor'] ?? 0) > 0 => self::montar('at', 'em Negativações', 'olho', $achado['resumo']),
            CreditoEstudio::ehFonte($chave) && $n !== null => self::contar('at', $n, 'olho', 'Negativação', 'Negativações'),
            CreditoEstudio::ehFonte($chave) => self::montar('achou', $achado['resumo'], 'check'),
            $chave === 'protestos' => self::contar('at', $n, 'olho', 'Protesto'),
            $chave === 'falencias' => self::contar('at', null, 'olho', 'Falência'),
            str_contains($chave, 'cadin') => self::contar('at', null, 'olho', 'No Cadin'),
            $familia === 'dividas' => isset($achado['valor'])
                ? self::montar('at', 'em Dívida', 'olho', self::reais($achado['valor'])) : self::montar('at', 'Dívida Ativa', 'olho'),
            $chave === 'cadastro' => self::contar('achou', $n, 'pessoas', 'Sócio', sem: 'Quadro de Sócios'),
            $chave === 'participacao_societaria' => self::contar('achou', $n, 'predio', 'Empresa', sem: 'Participação Societária'),
            $chave === 'pesquisa_previa_bens' => self::contar('achou', $n, 'casa', 'Imóvel', 'Imóveis', 'Indício de Imóvel'),
            $familia === 'rural' => self::contar('achou', $n, 'casa', 'Imóvel Rural', 'Imóveis Rurais'),
            $familia === 'localizar' => self::contar('achou', $n, 'telefone', 'Contato', sem: 'Contatos'),
            $familia === 'processos' => self::contar('achou', $n, 'balanca', 'Processo', sem: 'Processos Encontrados'),
            // Listas de sanções e de restrição pedem atenção.
            str_starts_with($chave, 'mte_') || (FamiliaEstudio::categoria($chave) === 'integridade'
                && $chave !== 'pep_cgu') => self::montar('at', Str::limit(NomeFonte::de($chave), 30), 'olho'),
            default => self::montar('achou', Str::limit(NomeFonte::de($chave), 30), 'check'),
        };
    }

    public static function pendente(array $certidao): bool
    {
        return $certidao['achou'] && (bool) preg_match('/positiva(?! com efeito)|irregular/iu', (string) $certidao['resumo']);
    }

    public static function contar(string $estado, ?int $n, string $icone, string $um, ?string $varios = null, ?string $sem = null): array
    {
        return $n === null ? self::montar($estado, $sem ?? $um, $icone)
            : self::montar($estado, $n === 1 ? $um : ($varios ?? $um.'s'), $icone, (string) $n);
    }

    public static function montar(string $estado, string $texto, ?string $icone, ?string $numero = null): array
    {
        return ['estado' => $estado, 'numero' => $numero, 'texto' => $texto,
            'icone' => $icone ?? ($estado === 'ok' ? 'check' : 'olho')];
    }

    private static function cpf(array $achado): string
    {
        return Str::limit(Str::replaceStart('Cpf ', 'CPF ', Str::title((string) $achado['resumo'])), 30);
    }

    /** O total que a fonte informou, curto para caber no selo: R$ 850, R$ 3,3 mil, R$ 48 mil, R$ 1,4 mi. */
    private static function reais(float $valor): string
    {
        [$n, $escala] = match (true) {
            $valor >= 1e9 => [$valor / 1e9, ' bi'],
            $valor >= 1e6 => [$valor / 1e6, ' mi'],
            $valor >= 1e3 => [$valor / 1e3, ' mil'],
            default => [$valor, ''],
        };
        $texto = number_format($n, $escala !== '' && $n < 10 ? 1 : 0, ',', '.');

        return 'R$ '.preg_replace('/,0$/', '', $texto).$escala;
    }
}
