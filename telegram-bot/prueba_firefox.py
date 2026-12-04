
from playwright.sync_api import sync_playwright

with sync_playwright() as p:
    browser = p.firefox.launch(
        headless=False
    )

    page = browser.new_page()
    page.goto(
        "https://policia.ruat.gob.bo/PoliciaWeb/Administracion/menuPrincipal/armadoSubmenu.do"
    )

    print("Firefox abierto correctamente.")
    input("Presiona ENTER para cerrar el navegador...")

    browser.close()
