#!/usr/bin/env python3
"""
Proyectos de toda la Cámara en el mandato actual (desde el 10/12/2025): qué se presentó, quién lo presentó, qué bloque presenta más,
en qué temas presenta cada bloque, qué está en tratamiento y un tablero de actividad por legislador y por bloque.

Fuentes (las mismas que ya usa el sitio, sin datos nuevos de terceros):
  Diputados
    storage/oficial/hcdn/proyectos_parlamentarios.csv.gz  "Proyectos parlamentarios" (datos.hcdn.gob.ar): un autor por proyecto, como texto.
    storage/oficial/hcdn/giros_comisiones.csv.gz          "Giro a Comisiones": comisión y orden de giro de cada proyecto.
    storage/oficial/ckan/hcdn/dictamenes/                 "Dictámenes" (CSV + manifest con sha256).
    storage/verificado/proyectos/<slug>.json              proyectos de cada diputado actual, ya atribuidos por nombre completo y mandato
                                                          (construir_proyectos.py): el autor se toma de ahí, no se vuelve a adivinar.
  Senado
    storage/verificado/proyectos/s-<slug>.json            proyectos de cada senador actual según su página en senado.gob.ar (por ID oficial),
                                                          con el rol: "p" primer firmante, "f" firmó con otros, "n" sin dato.
    storage/oficial/senado/giros_proyectos.json.gz        giros a comisiones de esos proyectos (senado.gob.ar, verExp).
  Ambas
    storage/verificado/legisladores.json                  bloque actual, fecha de inicio del mandato.
    storage/verificado/votaciones_mandato_actual.json     presentismo en las votaciones nominales válidas del mandato.
    storage/verificado/comisiones_diputados.json          comisiones que integra cada diputado y su cargo.
    storage/verificado/votaciones/indice.json             títulos de las votaciones de Diputados ("O.D. N") para saber si un dictamen se votó.
    scripts/ejes_por_comision.csv                         eje temático de cada comisión (decisión de Marcelo del 1/11/2026).

Reglas:
  - Período: desde el 10/12/2025 (composición actual de las cámaras) hasta el último proyecto de cada archivo.
  - Bloque: el bloque ACTUAL del legislador (legisladores.json). Quien cambió de bloque en el período cuenta en el actual.
    Autores que ya no son legisladores, el Poder Ejecutivo o las comisiones no se atribuyen a ningún bloque.
  - Senado: cada proyecto se cuenta una sola vez (aparece en la página de cada firmante) y se atribuye al bloque de su primer firmante.
    Las firmas como cofirmante se cuentan aparte. Comunicaciones y notas (CO, CC) no son proyectos (ya descartadas en construir_proyectos.py).
  - Tema: comisión de primer giro (orden 1) y, con la tabla de ejes, el eje temático. Una comisión puede no tener eje.
  - Reconocimiento: la misma regla de texto que construir_proyectos.py (beneplácito, homenaje, declarar de interés...).
  - En tratamiento: (a) expedientes con cámara de origen Senado que entraron a Diputados (proyectos que el Senado aprobó y mensajes o comunicaciones que remite);
    (b) órdenes del día (dictámenes numerados) con fecha en el período, y si una votación nominal de Diputados posterior trae ese número;
    (c) proyectos de ley con estado parlamentario: entraron en el año parlamentario 2025 o 2026 (períodos 143 y 144). Ley 13.640, art. 1:
        el proyecto de ley que no obtiene sanción en una de las Cámaras en el año parlamentario en que entró o en el siguiente caduca.
        No se sabe cuáles se sancionaron después de 2019 (el archivo "Resultado de proyectos" termina en 2019): se informa como "pueden tratarse".
  - Actividad: no se calcula un puntaje único. Cada indicador va por separado, con la mediana de la cámara.

Salidas (storage/verificado/proyectos_camara/):
  resumen.json      totales, bloques, temas por bloque, actividad por legislador, conteos de "en tratamiento" y controles
  lista_D.json      proyectos de Diputados del período: [id, fecha, tipo, expediente, título, autor, slug, bloque, comisión, eje, reconoc., dictamen, origen]
                    origen: legislador (diputado en ejercicio), ejecutivo (mensaje del Poder Ejecutivo), otro_diputado (ya no está en ejercicio), comision
  lista_S.json      proyectos de senadores actuales del período: [ref, fecha, tipo, expediente, extracto, slug primer firmante, [slugs firmantes], bloque, comisión, eje, reconoc.]
  tratamiento.json  venidos en revisión del Senado y órdenes del día del período

Uso:  python3 -I scripts/construir_proyectos_camara.py   (después de construir_proyectos.py)
"""
import collections, csv, datetime, gzip, hashlib, html, io, json, re, statistics, sys, unicodedata
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
VER = RAIZ / "storage" / "verificado"
OFI = RAIZ / "storage" / "oficial"
DICT = OFI / "ckan" / "hcdn" / "dictamenes"
DESDE = "2025-12-10"
sys.path.insert(0, str(Path(__file__).resolve().parent))
from construir_datos import titulo as titulo_lindo  # noqa: E402
from construir_proyectos import es_reconocimiento, recortar  # noqa: E402

EJES = ["Salud", "Educación", "Industria", "Comercio", "Previsión Social", "Medio Ambiente", "Seguridad", "Género",
        "Federalismo", "Transparencia", "Tecnología"]
TIPOS = {"LEY": "Ley", "RESOLUCION": "Resolucion", "DECLARACION": "Declaracion", "MENSAJE Y PROYECTO DE LEY": "Ley", "MENSAJE": "Mensaje",
         "COMUNICACION": "Comunicacion"}
MIN_MESES = 3  # meses en funciones para entrar en las medianas


def norm(s: str) -> str:
    s = unicodedata.normalize("NFKD", (s or "").upper()).encode("ascii", "ignore").decode()
    return re.sub(r"\s+", " ", s).strip()


def norm_com(s: str) -> str:
    return re.sub(r"^(DE LA |DE LOS |DE LAS |DE )", "", norm(s))


TILDES = {"publica": "pública", "publico": "público", "economia": "economía", "economias": "economías", "energia": "energía",
          "tecnologia": "tecnología", "tecnologias": "tecnologías", "informatica": "informática", "ganaderia": "ganadería", "mineria": "minería",
          "analisis": "análisis", "regimenes": "regímenes", "politica": "política", "politicas": "políticas", "defensoria": "defensoría",
          "tramite": "trámite", "juridico": "jurídico", "ecologia": "ecología", "garantias": "garantías", "petroleo": "petróleo", "interes": "interés",
          "transito": "tránsito", "codigos": "códigos", "pais": "país", "familia": "familia"}


def con_tildes(t: str) -> str:
    """Repone tildes en las palabras más comunes de los nombres de comisión ("Accion Social y Salud Publica" -> "Acción Social y Salud Pública")."""
    def una(m):
        w = m.group(0)
        lw = w.lower()
        r = TILDES.get(lw) or (re.sub(r"(c|s)ion$", r"\1ión", lw) if re.search(r"[cs]ion$", lw) else lw)
        r = re.sub(r"(c|s)iones$", r"\1iones", r)
        return r[:1].upper() + r[1:] if w[:1].isupper() else r
    return re.sub(r"[A-Za-zÁÉÍÓÚáéíóúÑñ]+", una, t)


def leer(nombre):
    return json.loads((VER / nombre).read_text(encoding="utf-8"))


def meses_entre(a: str, b: str) -> float:
    d = (datetime.date.fromisoformat(b) - datetime.date.fromisoformat(a)).days + 1
    return max(0.0, d / 30.4375)


def main() -> int:
    legs = leer("legisladores.json")
    clave = lambda l: ("s:" if l["camara"] == "Senadores" else "") + l["slug"]
    por_clave = {clave(l): l for l in legs}

    tabla_ejes = {}
    for r in csv.DictReader(open(RAIZ / "scripts" / "ejes_por_comision.csv", encoding="utf-8")):
        ejes = [e for e in r["ejes"].split("|") if e]
        if any(e not in EJES for e in ejes):
            raise SystemExit(f"eje desconocido en ejes_por_comision.csv: {r}")
        tabla_ejes[norm_com(r["comision"])] = ejes

    def ejes_de(com: str) -> list:
        return tabla_ejes.get(norm_com(com), []) if com else []

    def lindo(com: str) -> str:
        """Nombre de comisión para mostrar: el archivo de Diputados lo trae en mayúsculas y sin tildes."""
        return con_tildes(_lindo(com))

    def _lindo(com: str) -> str:
        c = re.sub(r"\s+", " ", com or "").strip()
        c = re.sub(r"^(DE LA |DE LOS |DE LAS |DE )", "", c, flags=re.I)
        return titulo_lindo(c) if c else ""

    # ---------------- Diputados
    autor_de = {}   # PROYECTO_ID -> slug de diputado actual (atribución de construir_proyectos.py)
    for l in legs:
        if l["camara"] != "Diputados":
            continue
        ruta = VER / "proyectos" / f"{l['slug']}.json"
        if ruta.exists():
            for x in json.loads(ruta.read_text(encoding="utf-8"))["proyectos"]:
                autor_de[x[0]] = l["slug"]

    giro1 = {}
    with gzip.open(OFI / "hcdn" / "giros_comisiones.csv.gz", "rt", encoding="utf-8-sig", newline="") as f:
        for r in csv.DictReader(f):
            o = int(r["ORDEN"]) if r["ORDEN"].strip().isdigit() else 99
            if r["PROYECTO_ID"] not in giro1 or o < giro1[r["PROYECTO_ID"]][1]:
                giro1[r["PROYECTO_ID"]] = (r["COMISION"].strip(), o)

    # Dictámenes (con control de sha256, igual que construir_cruces.py)
    man = json.loads((DICT / "manifest.json").read_text(encoding="utf-8"))
    ruta_d = next(iter(sorted(DICT.glob("*Dictamenes.csv.gz"))))
    crudo = gzip.open(ruta_d).read()
    if hashlib.sha256(crudo).hexdigest() not in {r["sha256"] for r in man["recursos"].values()}:
        raise SystemExit("el CSV de dictámenes no coincide con el sha256 del manifest")
    dict_de = collections.defaultdict(list)              # proyecto -> [(numero, fecha)]
    ods = collections.defaultdict(lambda: {"giros": {}, "proyectos": set()})   # (numero, fecha) -> giros y proyectos
    fechas_od = collections.defaultdict(set)
    for r in csv.DictReader(io.StringIO(crudo.decode("utf-8-sig"))):
        num, fecha = r["NUMERO"].strip(), (r["FECHA"] or "")[:10]
        if not num.isdigit() or not fecha:
            continue
        dict_de[r["EXPEDIENTE"]].append((int(num), fecha))
        if not r["TIPO"].strip().upper().startswith("ORDEN"):
            continue
        o = ods[(int(num), fecha)]
        if r["GIRO"].strip():
            g = r["GIRO"].strip()
            o["giros"][g] = min(o["giros"].get(g, 99), int(r["ORDEN"]) if r["ORDEN"].strip().isdigit() else 99)
        o["proyectos"].add(r["EXPEDIENTE"])
        fechas_od[int(num)].add(fecha)

    # Votaciones de Diputados del mandato con número de orden del día en el título
    re_od = re.compile(r"\b(?:O\.?\s?D\.?|ORDEN DEL DIA)\s*(?:N[º°O]\.?\s*)?(\d{1,4})\b")
    votado = {}   # (numero, fecha del OD) -> id de votación
    for v in leer("votaciones/indice.json"):
        if v["c"] != "D" or v["f"] < DESDE or not v.get("tiene_detalle"):
            continue
        for n in {int(x) for x in re_od.findall(norm(v["t"]))}:
            cands = [f for f in fechas_od.get(n, ()) if f <= v["f"] and (datetime.date.fromisoformat(v["f"]) - datetime.date.fromisoformat(f)).days <= 400]
            if cands:
                votado.setdefault((n, max(cands)), v["id"])

    proyectos_csv = []
    with gzip.open(OFI / "hcdn" / "proyectos_parlamentarios.csv.gz", "rt", encoding="utf-8-sig", newline="") as f:
        proyectos_csv = list(csv.DictReader(f))
    hasta_d = max(p["PUBLICACION_FECHA"][:10] for p in proyectos_csv)

    lista_d, revision, cuenta = [], [], collections.Counter()
    estado_parl = collections.Counter()
    for p in proyectos_csv:
        fecha = p["PUBLICACION_FECHA"][:10]
        tipo_raw = p["TIPO"].strip().upper()
        tipo = TIPOS.get(tipo_raw, p["TIPO"].capitalize())
        periodo = p["PUBLICACION_ID"][4:7]
        if tipo == "Ley" and periodo in ("143", "144") and p["CAMARA_ORIGEN"] == "Diputados":
            estado_parl[periodo] += 1
        if fecha < DESDE:
            continue
        tit = recortar(html.unescape(p["TITULO"]), 300)
        com = giro1.get(p["PROYECTO_ID"], ("", 0))[0]
        if p["CAMARA_ORIGEN"] != "Diputados":
            revision.append([p["PROYECTO_ID"], fecha, tipo, p["EXP_DIPUTADOS"].strip(), p["EXP_SENADO"].strip(), tit,
                             titulo_lindo(p["AUTOR"].strip()), lindo(com)])
            cuenta["revision"] += 1
            continue
        slug = autor_de.get(p["PROYECTO_ID"], "")
        if slug:
            bloque, origen = por_clave[slug]["bloque"], "legislador"
        elif tipo_raw.startswith("MENSAJE"):
            bloque, origen = "", "ejecutivo"
        elif "," in p["AUTOR"]:
            bloque, origen = "", "otro_diputado"
        else:
            bloque, origen = "", "comision"
        cuenta["d_" + origen] += 1
        ds = sorted(dict_de.get(p["PROYECTO_ID"], []), key=lambda x: x[1])
        lista_d.append([p["PROYECTO_ID"], fecha, tipo, p["EXP_DIPUTADOS"].strip(), tit, titulo_lindo(p["AUTOR"].strip()), slug, bloque,
                        lindo(com), (ejes_de(com) or [""])[0], es_reconocimiento(tipo, tit), (f"{ds[0][0]}|{ds[0][1]}" if ds else ""), origen])
    lista_d.sort(key=lambda x: (x[1], x[3]), reverse=True)
    revision.sort(key=lambda x: x[1], reverse=True)

    # Órdenes del día del período
    ods_periodo = []
    titulo_de = {p["PROYECTO_ID"]: (p["EXP_DIPUTADOS"].strip(), recortar(html.unescape(p["TITULO"]), 220), titulo_lindo(p["AUTOR"].strip()), TIPOS.get(p["TIPO"].strip().upper(), p["TIPO"].capitalize())) for p in proyectos_csv}
    for (num, fecha), o in ods.items():
        if fecha < DESDE:
            continue
        cab = min(o["giros"].items(), key=lambda kv: (kv[1], kv[0]))[0] if o["giros"] else ""
        proys = []
        for pid in sorted(o["proyectos"]):
            exp, tit, aut, tp = titulo_de.get(pid, ("", "", "", ""))
            proys.append([pid, exp, tp, tit, aut, autor_de.get(pid, "")])
        ods_periodo.append([num, fecha, lindo(cab), sorted({lindo(g) for g in o["giros"]}), proys, votado.get((num, fecha), "")])
    ods_periodo.sort(key=lambda x: (x[1], x[0]), reverse=True)

    # ---------------- Senado
    giros_s = json.loads(gzip.open(OFI / "senado" / "giros_proyectos.json.gz", "rt", encoding="utf-8").read())["giros"]
    sen = {}   # ref -> registro
    for l in legs:
        if l["camara"] != "Senadores":
            continue
        ruta = VER / "proyectos" / f"s-{l['slug']}.json"
        if not ruta.exists():
            continue
        for x in json.loads(ruta.read_text(encoding="utf-8"))["proyectos"]:
            if x[1] < DESDE:
                continue
            r = sen.setdefault(x[0], {"x": x, "firm": [], "p": ""})
            r["firm"].append(l["slug"])
            if x[7] == "p":
                if r["p"] and r["p"] != l["slug"]:
                    raise SystemExit(f"dos primeros firmantes para {x[0]}: {r['p']} y {l['slug']}")
                r["p"] = l["slug"]
    lista_s, sin_giro_s = [], 0
    for ref, r in sen.items():
        x = r["x"]
        gs = sorted(giros_s.get(ref, []), key=lambda g: g[1] if g[1] is not None else 99)
        com = gs[0][0] if gs else ""
        sin_giro_s += int(not gs)
        bloque = por_clave["s:" + r["p"]]["bloque"] if r["p"] else ""
        lista_s.append([ref, x[1], x[2], x[3], x[4], r["p"], sorted(set(r["firm"])), bloque, lindo(com), (ejes_de(com) or [""])[0], x[8]])
    lista_s.sort(key=lambda x: (x[1], x[0]), reverse=True)
    hasta_s = max((x[1] for x in lista_s), default=DESDE)

    # ---------------- Bloques, temas y actividad
    vot = leer("votaciones_mandato_actual.json")
    com_dip = collections.defaultdict(lambda: {"n": 0, "cargos": 0})
    for c in leer("comisiones_diputados.json"):
        for i in c.get("integrantes", []):
            com_dip[i["slug"]]["n"] += 1
            com_dip[i["slug"]]["cargos"] += int(bool(re.search(r"president|secretari", (i.get("cargo") or ""), re.I)))

    salida_cam = {}
    for cam, lista, hasta in (("Diputados", lista_d, hasta_d), ("Senadores", lista_s, hasta_s)):
        es_s = cam == "Senadores"
        miembros = [l for l in legs if l["camara"] == cam]
        act = {}
        for l in miembros:
            ini = max(DESDE, l.get("inicio") or DESDE)
            v = vot.get(clave(l), {})
            act[l["slug"]] = {"meses": round(meses_entre(ini, hasta), 1) if ini <= hasta else 0.0, "proyectos": 0, "ley": 0, "reconocimientos": 0,
                              "con_dictamen": 0, "ley_con_dictamen": 0, "firmados": 0,
                              "votaciones": v.get("votaciones", 0), "emitio": v.get("emitio", 0), "voto_pct": v.get("voto_pct"),
                              "comisiones": com_dip[l["slug"]]["n"] if not es_s else None, "cargos_comision": com_dip[l["slug"]]["cargos"] if not es_s else None}
        tipos = collections.Counter()
        por_bloque = collections.defaultdict(lambda: {"proyectos": 0, "ley": 0, "reconocimientos": 0, "con_dictamen": 0,
                                                       "comisiones": collections.Counter(), "ejes": collections.Counter(), "con_comision": 0})
        tot_com, tot_ejes, tot_con_com = collections.Counter(), collections.Counter(), 0
        for x in lista:
            tipos[x[2]] += 1
            if es_s:
                slug, bloque, com, eje, rec, dic = x[5], x[7], x[8], x[9], x[10], False
                for f_ in x[6]:
                    if f_ != slug:
                        act[f_]["firmados"] += 1
            else:
                slug, bloque, com, eje, rec, dic = x[6], x[7], x[8], x[9], x[10], bool(x[11])
            if com:
                tot_com[com] += 1; tot_con_com += 1
                if eje:
                    tot_ejes[eje] += 1
            if not slug:
                continue
            a = act[slug]
            a["proyectos"] += 1; a["ley"] += int(x[2] == "Ley"); a["reconocimientos"] += rec
            a["con_dictamen"] += int(dic); a["ley_con_dictamen"] += int(dic and x[2] == "Ley")
            b = por_bloque[bloque]
            b["proyectos"] += 1; b["ley"] += int(x[2] == "Ley"); b["reconocimientos"] += rec; b["con_dictamen"] += int(dic)
            if com:
                b["comisiones"][com] += 1; b["con_comision"] += 1
                if eje:
                    b["ejes"][eje] += 1
        bloques_out = []
        miembros_por_bloque = collections.defaultdict(list)
        for l in miembros:
            miembros_por_bloque[l["bloque"]].append(l)
        for bloque, ms in miembros_por_bloque.items():
            b = por_bloque.get(bloque) or {"proyectos": 0, "ley": 0, "reconocimientos": 0, "con_dictamen": 0, "comisiones": collections.Counter(), "ejes": collections.Counter(), "con_comision": 0}
            meses = sum(act[l["slug"]]["meses"] for l in ms)
            vals = [act[l["slug"]]["proyectos"] for l in ms if act[l["slug"]]["meses"] >= MIN_MESES]
            pres = [act[l["slug"]]["voto_pct"] for l in ms if act[l["slug"]]["voto_pct"] is not None and act[l["slug"]]["votaciones"] >= 10]
            bloques_out.append({
                "bloque": bloque, "legisladores": len(ms), "meses": round(meses, 1), "proyectos": b["proyectos"], "ley": b["ley"],
                "reconocimientos": b["reconocimientos"], "con_dictamen": b["con_dictamen"],
                "por_legislador_mes": round(b["proyectos"] / meses, 2) if meses else None,
                "mediana_proyectos": statistics.median(vals) if vals else None,
                "mediana_presentismo": round(statistics.median(pres), 1) if pres else None,
                "con_comision": b["con_comision"],
                "comisiones": [[c, n] for c, n in b["comisiones"].most_common(6)],
                "ejes": [[e_, b["ejes"][e_]] for e_ in EJES if b["ejes"][e_]],
            })
        bloques_out.sort(key=lambda b: (-b["proyectos"], b["bloque"]))
        validos = [a for a in act.values() if a["meses"] >= MIN_MESES]
        def med(k):
            xs = [a[k] for a in validos if a[k] is not None]
            return statistics.median(xs) if xs else None
        sin_autor = sum(1 for x in lista if not (x[5] if es_s else x[6]))
        salida_cam[cam] = {
            "hasta": hasta, "total": len(lista), "por_tipo": dict(tipos.most_common()), "sin_bloque": sin_autor,
            "bloques": bloques_out, "actividad": act,
            "medianas": {k: med(k) for k in ("proyectos", "ley", "reconocimientos", "con_dictamen", "voto_pct", "firmados", "comisiones")},
            "legisladores_en_medianas": len(validos),
            "comisiones": [[c, n] for c, n in tot_com.most_common(12)], "con_comision": tot_con_com,
            "ejes": [[e_, tot_ejes[e_]] for e_ in EJES if tot_ejes[e_]],
        }

    # Controles: cada proyecto atribuido suma una vez en su legislador y en su bloque.
    for cam, s in salida_cam.items():
        suma_leg = sum(a["proyectos"] for a in s["actividad"].values())
        suma_blo = sum(b["proyectos"] for b in s["bloques"])
        if not (suma_leg == suma_blo == s["total"] - s["sin_bloque"]):
            raise SystemExit(f"{cam}: los totales no cuadran: legisladores {suma_leg}, bloques {suma_blo}, total {s['total']} - sin bloque {s['sin_bloque']}")

    out = VER / "proyectos_camara"
    out.mkdir(exist_ok=True)
    resumen = {
        "_meta": {"desde": DESDE, "hasta": {"Diputados": hasta_d, "Senadores": hasta_s}, "min_meses": MIN_MESES,
                  "autores_diputados": {k[2:]: v for k, v in cuenta.items() if k.startswith("d_")},
                  "revision_del_senado": cuenta["revision"], "ordenes_del_dia": len(ods_periodo),
                  "ordenes_del_dia_votadas": sum(1 for o in ods_periodo if o[5]),
                  "senado_sin_giro": sin_giro_s,
                  "estado_parlamentario_ley": {"2025": estado_parl["143"], "2026": estado_parl["144"]},
                  "fuente_dictamenes_sha256": hashlib.sha256(crudo).hexdigest()},
        **salida_cam,
    }
    (out / "resumen.json").write_text(json.dumps(resumen, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    (out / "lista_D.json").write_text(json.dumps(lista_d, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    (out / "lista_S.json").write_text(json.dumps(lista_s, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    (out / "tratamiento.json").write_text(json.dumps({"revision": revision, "ordenes_del_dia": ods_periodo}, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    for cam, s in salida_cam.items():
        print(f"{cam}: {s['total']} proyectos hasta {s['hasta']}, {s['sin_bloque']} sin legislador actual; bloques: " +
              ", ".join(f"{b['bloque']} {b['proyectos']}" for b in s["bloques"][:6]))
    print(f"Diputados, autores: {dict(cuenta)}; órdenes del día del período: {len(ods_periodo)} ({resumen['_meta']['ordenes_del_dia_votadas']} con votación nominal); "
          f"Senado sin giro: {sin_giro_s}; proyectos de ley con estado parlamentario: {dict(estado_parl)}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
