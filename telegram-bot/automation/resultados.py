
def extraer_tabla_seccion(page, titulo):
    """
    Extrae los pares encabezado/valor de una sección
    identificada por su encabezado h3.
    """

    encabezado = page.locator("h3").filter(
        has_text=titulo
    ).first

    tabla = encabezado.locator(
        "xpath=following-sibling::table[1]"
    )

    filas = tabla.locator("tr").evaluate_all("""
        filas => filas.map(fila =>
            Array.from(fila.children).map(celda => ({
                tipo: celda.tagName.toLowerCase(),
                texto: celda.innerText.trim()
            }))
        )
    """)

    resultado = {}

    for fila in filas:
        for i, celda in enumerate(fila):
            if (
                celda["tipo"] == "th"
                and i + 1 < len(fila)
                and fila[i + 1]["tipo"] == "td"
            ):
                resultado[celda["texto"]] = fila[i + 1]["texto"]

    return resultado


def extraer_resultados(page):
    """
    Extrae las secciones del resultado de consulta RUAT.
    """

    page.locator("h1").filter(
        has_text="CONSULTA VEHICULOS DIPROVE"
    ).wait_for(timeout=15000)

    resultados = {
        "identificacion": extraer_tabla_seccion(
            page, "Identificación"
        ),

        "vehiculo": extraer_tabla_seccion(
            page, "Datos Vehículo"
        ),

        "propietario": extraer_tabla_seccion(
            page, "Propietario"
        ),
    }

    observaciones = page.locator(
        "span.etiqueta"
    ).first

    resultados["observaciones"] = (
        observaciones.inner_text().strip()
        if observaciones.count() > 0
        else None
    )

    return resultados
