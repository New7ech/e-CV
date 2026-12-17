"""Convertit un fichier Word en PDF avec LibreOffice, champs mis à jour.

Usage : python word-en-pdf.py <soffice> <entree.docx> <sortie.pdf> <dossier-profil>

LibreOffice ouvre le document, met à jour les champs (numéros des légendes),
le sommaire, la table des matières et les listes des tableaux et des
figures, puis l'enregistre en PDF. Le profil LibreOffice est propre à chaque
conversion, pour que plusieurs conversions puissent tourner en même temps.

Il faut le Python qui accompagne LibreOffice (module « uno ») :
python3-uno sous Debian/Ubuntu, program\\python.exe sous Windows.
"""

import os
import subprocess
import sys
import time

import uno
from com.sun.star.beans import PropertyValue


def propriete(nom, valeur):
    p = PropertyValue()
    p.Name = nom
    p.Value = valeur
    return p


def main():
    soffice, entree, sortie, profil = sys.argv[1:5]
    tube = "ecv%d_%d" % (os.getpid(), int(time.time() * 1000) % 100000)

    processus = subprocess.Popen(
        [
            soffice,
            "-env:UserInstallation=" + uno.systemPathToFileUrl(os.path.abspath(profil)),
            "--headless",
            "--invisible",
            "--nologo",
            "--norestore",
            "--nodefault",
            "--accept=pipe,name=%s;urp;" % tube,
        ],
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )

    bureau = None
    try:
        local = uno.getComponentContext()
        resolveur = local.ServiceManager.createInstanceWithContext("com.sun.star.bridge.UnoUrlResolver", local)
        contexte = None
        # LibreOffice met quelques secondes à démarrer la première fois (création du profil).
        for _ in range(240):
            if processus.poll() is not None:
                raise RuntimeError("LibreOffice s'est arrêté au démarrage (code %s)" % processus.returncode)
            try:
                contexte = resolveur.resolve("uno:pipe,name=%s;urp;StarOffice.ComponentContext" % tube)
                break
            except Exception:
                time.sleep(0.25)
        if contexte is None:
            raise RuntimeError("LibreOffice n'a pas répondu")

        bureau = contexte.ServiceManager.createInstanceWithContext("com.sun.star.frame.Desktop", contexte)
        document = bureau.loadComponentFromURL(
            uno.systemPathToFileUrl(os.path.abspath(entree)), "_blank", 0, (propriete("Hidden", True),)
        )
        if document is None:
            raise RuntimeError("LibreOffice n'a pas pu ouvrir le fichier Word")

        document.getTextFields().refresh()
        index = document.getDocumentIndexes()
        # Deux passes : la seconde reprend les numéros de page décalés par la première.
        for _ in range(2):
            for i in range(index.getCount()):
                index.getByIndex(i).update()

        document.storeToURL(
            uno.systemPathToFileUrl(os.path.abspath(sortie)),
            (propriete("FilterName", "writer_pdf_Export"),),
        )
        document.close(True)
    finally:
        if bureau is not None:
            try:
                bureau.terminate()
            except Exception:
                pass
        try:
            processus.wait(timeout=30)
        except subprocess.TimeoutExpired:
            processus.kill()


if __name__ == "__main__":
    try:
        main()
    except Exception as erreur:  # message lisible pour Laravel
        sys.stderr.write("%s\n" % erreur)
        sys.exit(1)
