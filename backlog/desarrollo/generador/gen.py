# -*- coding: utf-8 -*-
import csv, sys, os, re
sys.path.insert(0, os.path.dirname(__file__))
from backlog import EPICS

PROTO = "Prototipo Plannio v16 (artifact «Plannio»)"
DOD = ["Criterios de aceptación cubiertos por pruebas automáticas (Pest en la API, Playwright en la pantalla).",
       "Pruebas de aislamiento entre agencias pasan (pruebas_aislamiento.sql y pruebas de la API).",
       "axe-core sin violaciones serias o críticas en la pantalla.",
       "Textos en español, formatos es-PE, igual al prototipo en escritorio y en 390 px.",
       "Revisión de código aprobada y pipeline en verde."]

def wiki_list(items, num=False):
    return "\n".join(("# " if num else "* ") + i for i in items) if items else "_No aplica._"

def prompt(e, s, key):
    alc = "\n".join("- " + a for a in s["alcance"])
    reg = "\n".join("- " + r for r in s["reglas"]) or "- (sin reglas adicionales)"
    ca = "\n".join("- " + c for c in s["criterios"])
    datos = ", ".join(s["datos"]) or "las tablas que correspondan en database/schema.sql y database/schema_ampliacion.sql"
    ruta = s["ruta"] if s["ruta"] not in ("—", "") else "no tiene pantalla propia"
    return ("Trabaja la historia " + key + " de Plannio: «" + s["summary"] + "».\n"
            "Antes de escribir código: lee CLAUDE.md, database/schema.sql, database/schema_ampliacion.sql y abre en el prototipo la pantalla " + ruta + ". "
            "Muéstrame un plan con los archivos que vas a crear o cambiar y espera mi aprobación.\n\n"
            "Qué construir:\n" + alc + "\n\nDatos: " + datos + "\n\nReglas que no se pueden romper:\n" + reg +
            "\n- Toda consulta corre con la agencia fijada (RLS); nunca uses el rol plannio_platform fuera de la consola del operador o del despachador.\n\n"
            "Cuándo está terminado:\n" + ca + "\n- Escribe primero las pruebas de estos criterios y luego el código hasta que pasen.\n"
            "- Corre Pint, PHPStan, ESLint, pruebas y axe; resume qué cambiaste y qué quedó pendiente.")

def story_desc(e, s, key):
    parts = []
    parts.append("h3. Historia\nComo *" + s["rol"] + "*, quiero " + s["quiero"] + ", para " + s["para"] + ".")
    parts.append("h3. Pantalla de referencia\n" + (PROTO + " → *" + s["ruta"] + "*" if s["ruta"] not in ("—", "") else "Sin pantalla propia (trabajo de base)."))
    parts.append("h3. Qué incluye\n" + wiki_list(s["alcance"]))
    parts.append("h3. Datos\n" + wiki_list(s["datos"]))
    parts.append("h3. Reglas de negocio\n" + wiki_list(s["reglas"]))
    parts.append("h3. Criterios de aceptación\n" + wiki_list(s["criterios"], num=True))
    parts.append("h3. Instrucción para Claude\n{noformat}\n" + prompt(e, s, key) + "\n{noformat}")
    parts.append("h3. Definición de terminado\n" + wiki_list(DOD))
    return "\n\n".join(parts)

def subtasks(s, key):
    L = set(s["labels"])
    out = []
    if s["sub"]:
        for x in s["sub"]:
            out.append((x, "Parte de " + key + ". Sigue la instrucción para Claude de la historia y limita el cambio a esta pieza."))
    else:
        if "backend" in L or not ({"frontend"} & L):
            out.append(("API y reglas: " + s["summary"], "Endpoints, servicios, policies, jobs y migraciones necesarias para " + key + ". Incluye validaciones en la API y registro en audit_events cuando cambie datos de negocio."))
        if "frontend" in L:
            out.append(("Pantalla: " + s["summary"], "Construir la pantalla o componente en Next.js igual al prototipo (" + s["ruta"] + "), con estados de carga, vacío y error, en escritorio y 390 px."))
    out.append(("Pruebas: " + s["summary"], "Convertir cada criterio de aceptación de " + key + " en prueba automática y agregar una prueba de aislamiento entre agencias si toca datos."))
    return out

def main(out_csv, out_md):
    rows = []
    md = ["# Plannio · backlog de desarrollo (Jira)", "",
          "Backlog completo para construir Plannio con Claude. Sin estimaciones ni asignaciones: el equipo las define en Jira. "
          "Cada historia trae pantalla de referencia del prototipo v16, datos de `schema.sql` y `schema_ampliacion.sql`, reglas, criterios de aceptación y una instrucción lista para Claude.", ""]
    n = 0; ns = 0; nt = 0
    for ei, e in enumerate(EPICS):
        eid = "E" + str(ei + 1)
        edesc = ("h3. Objetivo\n" + e["goal"] + "\n\nh3. Contexto\n" + e["desc"] + "\n\nh3. Historias\n" +
                 "\n".join("* " + e["key"] + "-" + str(i + 1).zfill(2) + " " + s["summary"] for i, s in enumerate(e["stories"])))
        rows.append(dict(id=eid, parent="", type="Epic", summary=e["name"], epic=e["name"], desc=edesc, prio="High", labels=e["labels"]))
        md += ["## " + e["key"] + " · " + e["name"], "", e["goal"], "", "> " + e["desc"], "",
               "| Clave | Historia | Pantalla | Prioridad |", "|---|---|---|---|"]
        for i, s in enumerate(e["stories"]):
            key = e["key"] + "-" + str(i + 1).zfill(2)
            sid = key
            labels = sorted(set(e["labels"] + s["labels"]))
            rows.append(dict(id=sid, parent=eid, type="Story", summary="[" + key + "] " + s["summary"], epic="", desc=story_desc(e, s, key), prio=s["prio"], labels=labels))
            ns += 1
            md.append("| " + key + " | " + s["summary"] + " | " + s["ruta"] + " | " + s["prio"] + " |")
            for j, (t, d) in enumerate(subtasks(s, key)):
                rows.append(dict(id=sid + "-" + str(j + 1), parent=sid, type="Sub-task", summary=t, epic="", desc=d, prio=s["prio"], labels=labels))
                nt += 1
        md.append("")
    maxl = max(len(r["labels"]) for r in rows)
    with open(out_csv, "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f, quoting=csv.QUOTE_ALL)
        w.writerow(["Issue Id", "Parent Id", "Issue Type", "Summary", "Epic Name", "Description", "Priority"] + ["Labels"] * maxl)
        for r in rows:
            w.writerow([r["id"], r["parent"], r["type"], r["summary"], r["epic"], r["desc"], r["prio"]] + r["labels"] + [""] * (maxl - len(r["labels"])))
    open(out_md, "w", encoding="utf-8").write("\n".join(md))
    print("épicas", len(EPICS), "historias", ns, "subtareas", nt, "filas", len(rows))

if __name__ == "__main__":
    main(sys.argv[1], sys.argv[2])
