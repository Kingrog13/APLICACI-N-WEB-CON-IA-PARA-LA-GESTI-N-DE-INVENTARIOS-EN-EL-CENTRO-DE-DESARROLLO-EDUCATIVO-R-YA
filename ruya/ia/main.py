"""
SIGIB-Rüya · Servidor de IA
Corre con: python main.py
Escucha en: http://localhost:8000
"""
import uvicorn
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from modelo import conectar, cargar_movimientos, cargar_insumos, \
                   predecir_demanda, detectar_anomalias, resumen_inventario

app = FastAPI(title="SIGIB-Rüya IA", version="1.0")

# Permite que PHP (localhost) consulte la API
app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://localhost", "http://127.0.0.1"],
    allow_methods=["GET"],
    allow_headers=["*"],
)


def get_conn():
    try:
        return conectar()
    except Exception as e:
        raise HTTPException(status_code=503, detail=f"No se pudo conectar a la BD: {e}")


@app.get("/")
def raiz():
    return {"sistema": "SIGIB-Rüya IA", "estado": "activo"}


@app.get("/predicciones")
def predicciones():
    conn = get_conn()
    try:
        df      = cargar_movimientos(conn)
        insumos = cargar_insumos(conn)
        return {"predicciones": predecir_demanda(df, insumos)}
    finally:
        conn.close()


@app.get("/anomalias")
def anomalias():
    conn = get_conn()
    try:
        df = cargar_movimientos(conn)
        return {"anomalias": detectar_anomalias(df)}
    finally:
        conn.close()


@app.get("/resumen")
def resumen():
    conn = get_conn()
    try:
        return resumen_inventario(conn)
    finally:
        conn.close()


@app.get("/analisis-completo")
def analisis_completo():
    """Endpoint principal: devuelve todo en una sola llamada."""
    conn = get_conn()
    try:
        df      = cargar_movimientos(conn)
        insumos = cargar_insumos(conn)
        return {
            "resumen":      resumen_inventario(conn),
            "predicciones": predecir_demanda(df, insumos),
            "anomalias":    detectar_anomalias(df),
        }
    finally:
        conn.close()


if __name__ == "__main__":
    print("=" * 50)
    print("  SIGIB-Rüya · Módulo de IA")
    print("  Servidor iniciado en http://localhost:8000")
    print("  Para detener: Ctrl + C")
    print("=" * 50)
    uvicorn.run(app, host="127.0.0.1", port=8000)
