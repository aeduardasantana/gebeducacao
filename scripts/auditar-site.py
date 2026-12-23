"""Auditoria de integração do site; sem dependências externas."""
from pathlib import Path
from html.parser import HTMLParser
from urllib.parse import urljoin, urlsplit, unquote
import xml.etree.ElementTree as ET
import json, re, sys, struct, time
from urllib.request import Request, urlopen

ROOT = Path(__file__).resolve().parents[1]
BASE = "https://gebeducacao.grupoeduardabispo.com.br"
SPECIAL = BASE + "/educacaoespecial/"
PRIVATE = SPECIAL + "acompanhamento/"
NS = {"s": "http://www.sitemaps.org/schemas/sitemap/0.9"}
def require(ok, reason):
    if not ok: raise AssertionError(reason)
class Page(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.tags=[]; self.feed(html)
    def handle_starttag(self, tag, attrs):
        self.tags.append((tag,dict(attrs)))
    def attrs(self, tag): return [a for t,a in self.tags if t==tag]

def audit():
    xml=ET.parse(ROOT/"sitemap.xml")
    urls=[x.text for x in xml.findall(".//s:loc",NS)]
    require(len(urls)==len(set(urls)) and SPECIAL in urls and PRIVATE in urls, "Sitemap inválido")
    require(all(u.startswith(BASE+"/") for u in urls), "Domínio incorreto")
    require("Allow: /" in (ROOT/"robots.txt").read_text(), "Robots")
    for url in urls:
        path=ROOT/urlsplit(url).path.lstrip("/")/"index.html"
        require(path.is_file(), f"Rota inexistente: {url}")
        html=path.read_text(encoding="utf-8"); p=Page(html)
        require("vlibras" in html.lower(), f"VLibras ausente: {url}")
        require(len(p.attrs("h1"))==1, f"H1: {url}")
        require([a.get("href") for a in p.attrs("link") if a.get("rel")=="canonical"]==[url], f"Canonical: {url}")
        require(not any("noindex" in a.get("content","").lower() for a in p.attrs("meta") if a.get("name")=="robots"), f"Noindex: {url}")
        if url == PRIVATE:
            # Dedicated conversion page intentionally omits institutional navigation.
            require(any(a.get("href","").startswith("https://wa.me/5562984443855") for a in p.attrs("a")), "Contato particular")
            require({"copy","png","pdf"}.issubset({a.get("id") for a in p.attrs("button")}), "Materiais de divulgação")
            require("Licenciada em Educação Especial" in html and "Fluente em Libras" in html and "Mundo Zuvá" in html and all(t in html for t in ("TEA","TDAH","surdez")), "Identidade e público prioritário")
            require("geb-educacao-logo" not in html and "GEB Educação" not in html, "Identidade exclusivamente pessoal")
            require(all(marker in html for marker in (".hero{padding:40px 0 48px", "gap:clamp(32px,6vw,85px);align-items:start}", ".portrait img{width:100%;height:auto;aspect-ratio:4/4.2;", ".hero{padding:28px 0 38px}")), "Layout compacto da abertura")
            require(any(urlsplit(a.get("src","")).path=="eduarda.jpg" for a in p.attrs("img")), "Foto profissional")
            require((path.parent/"eduarda.jpg").is_file(), "Arquivo da foto")
            js=(path.parent/"materiais.js").read_text(encoding="utf-8")
            require(all(t in js for t in ("pdfFromJPEG","image/png","navigator.clipboard","5562984443855")), "Exportações e compartilhamento")
        elif url == BASE + "/eja/lpensinomedio/":
            checkout="https://www.embaixadoresdosaber.com.br/oferta/MTgxNTI3MDc=/MjYwMg==#buyBTN"
            require(sum("data-buy" in a and a.get("href")=="#lead-dialog" for a in p.attrs("a"))>=4, "Identificação EJA")
            require('id="lead-dialog"' in html and html.count(" required")>=2 and "lead-skip" not in html, "Campos obrigatórios EJA")
            js=(path.parent/"app.js").read_text(encoding="utf-8")
            require(checkout in js and "await fetch(endpoint" in js and "window.location.assign(checkout)" in js, "Checkout após registro EJA")
            require((path.parent/"style.css").is_file() and (path.parent/"app.js").is_file() and (path.parent/"assets/estudante.webp").is_file(), "Arquivos da LP EJA")
            require("11 parcelas" in html and "R$ 150,00" in html, "Condições EJA")
        else:
            require(any(urljoin(url,a.get("href",""))==SPECIAL for a in p.attrs("a")), f"Link Educação Especial: {url}")
            require(any("data-menu-button" in a for a in p.attrs("button")), f"Menu: {url}")
        for a in p.attrs("script"):
            src=a.get("src")
            if src:
                resolved=urlsplit(urljoin(url,src))
                if resolved.netloc==urlsplit(BASE).netloc:
                    require((ROOT/unquote(resolved.path.lstrip("/"))).is_file(),f"Script inexistente: {src} ({url})")
        for blob in re.findall(r'<script[^>]+type="application/ld\+json"[^>]*>(.*?)</script>',html,re.S):
            json.loads(blob)
    lp=(ROOT/"educacaoespecial/index.html").read_text(encoding="utf-8")
    require(len(Page(lp).attrs("details"))==9, "FAQ")
    require("VLibras.Widget" in lp and "es-editorial-panel" in lp, "Acessibilidade ou painel visual ausente")
    require(any(urljoin(SPECIAL,a.get("href",""))==PRIVATE for a in Page(lp).attrs("a")), "Link da LP particular na página institucional")
    require("noindex" in (ROOT/"404.html").read_text(), "404 deve ficar sem indexação")
    logo=(ROOT/"assets/geb-educacao-logo.webp").read_bytes()
    require(logo[:4]==b"RIFF" and logo[8:12]==b"WEBP" and struct.unpack("<I",logo[4:8])[0]+8==len(logo),"Logo WebP incompleta")
    print(f"Auditoria local: {len(urls)} rotas, logo, scripts internos, FAQ, menu e SEO aprovados.")

def public():
    checks = {BASE+"/": "educacaoespecial/", SPECIAL: "es-editorial-panel", PRIVATE: "gap:clamp(32px,6vw,85px);align-items:start}", BASE+"/sitemap.xml":PRIVATE, PRIVATE+"materiais.js": "pdfFromJPEG"}
    for url,marker in checks.items():
        last=None
        for _ in range(3):
            try:
                with urlopen(Request(url+"?homologacao=20261130-4",headers={"User-Agent":"GEB-Site-Audit/1.0","Cache-Control":"no-cache"}),timeout=15) as response:
                    require(response.status==200, url)
                    require(marker in response.read().decode("utf-8"),f"Marcador não encontrado: {url}")
                last=None; break
            except Exception as exc:
                last=exc; time.sleep(5)
        require(last is None, f"Publicação não comprovada: {url}: {last}")
    with urlopen(Request(BASE+"/assets/geb-educacao-logo.webp?v=20261130-4",headers={"User-Agent":"GEB-Site-Audit/1.0"}),timeout=15) as response:
        data=response.read()
        require(data[:4]==b"RIFF" and data[8:12]==b"WEBP" and struct.unpack("<I",data[4:8])[0]+8==len(data),"Logo pública inválida")
    print("Auditoria pública: home, Educação Especial, LP particular, script de materiais, sitemap e logo acessíveis.")
if __name__=="__main__":
    public() if "--public" in sys.argv else audit()
