import { readFileSync } from "node:fs";

// Fixtures sem sessão. O Pest valida permissões, cotas reais, rotas e CSRF.
export function componentes(html) {
    const view = (name) => readFileSync("resources/views/components/estudio/" + name + ".blade.php", "utf8");
    const sidebar = view("sidebar")
        .replace(/@if .*|@endif|@csrf/g, "")
        .replace(/{{ .*NomePlano.* }}/, "Comercial")
        .replace(/<x-franquia-consumo .*\/>/, `
            <svg class="studioMeter" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M8 15v-3m4 3V8m4 7v-5"/></svg>
            <span class="studioAvailable">Livres</span>
            <span class="studioQuota" data-franquia="consultas">
                <span>Consultas <span class="studioPeriod">hoje</span></span>
                <span class="studioAmount"><b>105</b><span class="studioOf"> de </span>175</span>
            </span>
            <span class="studioQuota" data-franquia="cartorio">
                <span>Cartório sem taxa <span class="studioPeriod">hoje</span></span>
                <span class="studioAmount"><b>3</b><span class="studioOf"> de </span>8</span>
            </span>
            <span class="studioQuota" data-franquia="especiais">
                <span>Especiais <span class="studioPeriod">no mês</span></span>
                <span class="studioAmount"><b>120</b><span class="studioOf"> de </span>150</span>
            </span>`);
    return html.replace("<x-estudio.sidebar />", sidebar)
        .replace("<x-estudio.header />", view("header").replace(/{{ .*? }}/g, ""));
}
