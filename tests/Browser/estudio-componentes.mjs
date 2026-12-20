import { readFileSync } from "node:fs";

// Fixtures sem sessão. O Pest valida permissões, cotas reais, rotas e CSRF.
export function componentes(html) {
    const view = (name) => readFileSync("resources/views/components/estudio/" + name + ".blade.php", "utf8");
    const sidebar = view("sidebar")
        .replace(/@if .*|@endif|@csrf/g, "")
        .replace(/{{ .*NomePlano.* }}/, "Empresarial")
        .replace(/<x-franquia-consumo .*\/>/, `
            <svg class="studioMeter" viewBox="0 0 32 32"><circle cx="16" cy="16" r="13"/></svg>
            <span class="studioQuota"><span>Consultas hoje</span><span><b>18</b> / 25</span></span>
            <span class="studioTrack"><span style="width:72%"></span></span>
            <span class="studioHint">Disponíveis até meia-noite</span>`);
    return html.replace("<x-estudio.sidebar />", sidebar)
        .replace("<x-estudio.header />", view("header"));
}
