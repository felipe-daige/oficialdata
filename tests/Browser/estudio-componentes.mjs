import { readFileSync } from "node:fs";

// Fixtures sem sessão. O Pest valida permissões, cotas reais, rotas e CSRF.
export function componentes(html) {
    const view = (name) => readFileSync("resources/views/components/estudio/" + name + ".blade.php", "utf8");
    const sidebar = view("sidebar")
        .replace(/@if .*|@endif|@csrf/g, "")
        .replace(/{{ .*NomePlano.* }}/, "Empresarial")
        .replace(/<x-franquia-consumo .*\/>/, `
            <span class="quotaTitle">Cotas disponíveis</span>
            <span class="quota"><span>Consultas hoje (inclui certidões)</span><strong>18 / 25</strong>
            <span class="quotaTrack"><span style="width:72%"></span></span></span>`);
    return html.replace("<x-estudio.sidebar />", sidebar)
        .replace(/<x-estudio.header([^>]*)>([\s\S]*?)<\/x-estudio.header>/g,
            (_, attrs, slot) => view("header")
                .replace(/@props.*/, "")
                .replace("{{ $tema }}", attrs.match(/tema="(.*?)"/)?.[1] || "theme")
                .replace("{{ $attributes }}", attrs)
                .replace("{{ $slot }}", slot));
}
