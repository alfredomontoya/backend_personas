
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE_DIR = Path(__file__).parent
PROFILE_DIR = BASE_DIR / "storage" / "ruat-profile"

PROFILE_DIR.mkdir(parents=True, exist_ok=True)

LOGIN_URL = (
    "https://policia.ruat.gob.bo/"
    "PoliciaWeb/Administracion/Autentificacion/index.do"
)

MENU_URL = (
    "https://policia.ruat.gob.bo/"
    "PoliciaWeb/Administracion/menuPrincipal/armadoSubmenu.do"
)

with sync_playwright() as p:
    context = p.firefox.launch_persistent_context(
        user_data_dir=str(PROFILE_DIR),
        headless=False,
    )

    page = context.pages[0] if context.pages else context.new_page()

    page.goto(LOGIN_URL, wait_until="domcontentloaded")

    print("Inicia sesión manualmente y resuelve el CAPTCHA.")

    input("Cuando hayas ingresado, presiona ENTER...")

    print("URL actual:", page.url)

    input("Presiona ENTER para comprobar el acceso al menú...")

    page.goto(MENU_URL, wait_until="domcontentloaded")

    print("URL después de intentar abrir el menú:", page.url)

    input(
        "Deja el navegador abierto. "
        "Presiona ENTER cuando quieras terminar..."
    )

    context.close()
