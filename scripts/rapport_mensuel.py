#!/usr/bin/env python3
"""Rapport mensuel ShopMaster — fonctions découpées (SRP)."""

import csv
import json
import logging
import os
import smtplib
import sqlite3
import sys
from datetime import datetime
from email import encoders
from email.mime.base import MIMEBase
from email.mime.multipart import MIMEMultipart
from email.mime.text import MIMEText

DB_PATH = os.path.join(os.path.dirname(__file__), '..', 'shopmaster.db')
SMTP_HOST = os.environ.get('SMTP_HOST', 'smtp.monhébergeur.fr')
SMTP_PORT = int(os.environ.get('SMTP_PORT', '587'))
SMTP_USER = os.environ.get('SMTP_USER', 'contact@shopmaster.fr')
SMTP_PASS = os.environ.get('SMTP_PASS', '')
EMAIL_DEST = os.environ.get('EMAIL_DEST', 'direction@shopmaster.fr')

logging.basicConfig(level=logging.INFO)


def periode_mois(mois: int, annee: int) -> tuple[str, str]:
    debut = f"{annee:04d}-{mois:02d}-01"
    if mois == 12:
        fin = f"{annee + 1:04d}-01-01"
    else:
        fin = f"{annee:04d}-{mois + 1:02d}-01"
    return debut, fin


def collecter_metriques(conn: sqlite3.Connection, debut: str, fin: str) -> dict:
    ca_row = conn.execute(
        """
        SELECT COALESCE(SUM(total), 0) as ca,
               COUNT(*) as nb,
               COALESCE(AVG(total), 0) as moy
        FROM commandes
        WHERE date_commande >= ? AND date_commande < ?
        AND statut NOT IN ('annulee')
        """,
        (debut, fin),
    ).fetchone()

    top_produits = conn.execute(
        """
        SELECT p.nom, p.ref, SUM(cl.quantite) as q,
               SUM(cl.quantite * cl.prix_unitaire) as total
        FROM commande_lignes cl
        JOIN produits p ON p.id = cl.produit_id
        JOIN commandes c ON c.id = cl.commande_id
        WHERE c.date_commande >= ? AND c.date_commande < ?
        AND c.statut != 'annulee'
        GROUP BY p.id ORDER BY total DESC LIMIT 5
        """,
        (debut, fin),
    ).fetchall()

    nouveaux_clients = conn.execute(
        """
        SELECT COUNT(*) as n FROM users
        WHERE date_inscription >= ? AND date_inscription < ?
        """,
        (debut, fin),
    ).fetchone()['n']

    return {
        'ca': ca_row['ca'],
        'nb_commandes': ca_row['nb'],
        'panier_moyen': ca_row['moy'],
        'nouveaux_clients': nouveaux_clients,
        'top_produits': top_produits,
    }


def formater_csv(metrics: dict, mois: int, annee: int) -> list[list[str]]:
    lignes = [
        ['Métrique', 'Valeur'],
        ['CA TTC', f"{metrics['ca']:.2f} €"],
        ['Nb commandes', str(metrics['nb_commandes'])],
        ['Panier moyen', f"{metrics['panier_moyen']:.2f} €"],
        ['Nouveaux clients', str(metrics['nouveaux_clients'])],
        [],
        ['Top produits', '', '', ''],
        ['Ref', 'Nom', 'Qté', 'CA'],
    ]
    for produit in metrics['top_produits']:
        lignes.append([
            produit['ref'],
            produit['nom'],
            str(produit['q']),
            f"{produit['total']:.2f} €",
        ])
    return lignes


def ecrire_csv(chemin: str, lignes: list[list[str]]) -> None:
    with open(chemin, 'w', newline='', encoding='utf-8-sig') as fichier_csv:
        writer = csv.writer(fichier_csv, delimiter=';')
        writer.writerows(lignes)


def envoyer_rapport_email(metrics: dict, chemin_csv: str, mois: int, annee: int) -> None:
    msg = MIMEMultipart()
    msg['From'] = SMTP_USER
    msg['To'] = EMAIL_DEST
    msg['Subject'] = f"Rapport mensuel {mois:02d}/{annee}"

    corps = f"""Bonjour,

Veuillez trouver ci-joint le rapport mensuel de {mois:02d}/{annee}.

Résumé :
- CA TTC : {metrics['ca']:.2f} €
- Commandes : {metrics['nb_commandes']}
- Panier moyen : {metrics['panier_moyen']:.2f} €
- Nouveaux clients : {metrics['nouveaux_clients']}

Cordialement,
ShopMaster (envoi automatique)"""
    msg.attach(MIMEText(corps, 'plain', 'utf-8'))

    with open(chemin_csv, 'rb') as fichier_csv:
        part = MIMEBase('application', 'octet-stream')
        part.set_payload(fichier_csv.read())
        encoders.encode_base64(part)
        part.add_header(
            'Content-Disposition',
            f'attachment; filename="rapport_{annee}_{mois:02d}.csv"',
        )
        msg.attach(part)

    if not SMTP_PASS:
        logging.warning('SMTP_PASS non défini — envoi email ignoré')
        return

    with smtplib.SMTP(SMTP_HOST, SMTP_PORT) as smtp:
        smtp.starttls()
        smtp.login(SMTP_USER, SMTP_PASS)
        smtp.send_message(msg)


def faire_rapport(mois: int, annee: int, conn: sqlite3.Connection) -> dict:
    debut, fin = periode_mois(mois, annee)
    metrics = collecter_metriques(conn, debut, fin)

    chemin_csv = f"/tmp/rapport_{annee}_{mois:02d}.csv"
    ecrire_csv(chemin_csv, formater_csv(metrics, mois, annee))

    try:
        envoyer_rapport_email(metrics, chemin_csv, mois, annee)
    except smtplib.SMTPException:
        logging.exception('Échec envoi rapport %02d/%04d', mois, annee)
        raise

    data = {
        'annee': annee,
        'mois': mois,
        **metrics,
        'genere_le': datetime.now().isoformat(),
    }
    chemin_json = f"/tmp/rapport_{annee}_{mois:02d}.json"
    with open(chemin_json, 'w', encoding='utf-8') as fichier_json:
        json.dump(data, fichier_json, ensure_ascii=False, indent=2, default=str)

    return data


def analyser_tendances(conn: sqlite3.Connection) -> list[dict]:
    maintenant = datetime.now()
    resultats = []

    for i in range(3):
        m = maintenant.month - i
        a = maintenant.year
        if m <= 0:
            m += 12
            a -= 1

        row = conn.execute(
            """
            SELECT COALESCE(SUM(total), 0) as ca, COUNT(*) as nb
            FROM commandes
            WHERE strftime('%Y-%m', date_commande) = ?
            AND statut != 'annulee'
            """,
            (f"{a:04d}-{m:02d}",),
        ).fetchone()

        resultats.append({'mois': f"{m:02d}/{a}", 'ca': row['ca'], 'nb': row['nb']})

    return resultats


def afficher_tendances(resultats: list[dict]) -> None:
    print("\n=== TENDANCES 3 DERNIERS MOIS ===")
    for row in resultats:
        print(f"  {row['mois']} : CA={row['ca']:.2f}€  Commandes={row['nb']}")

    if len(resultats) >= 2 and resultats[1]['ca'] > 0:
        variation = ((resultats[0]['ca'] - resultats[1]['ca']) / resultats[1]['ca']) * 100
        print(f"\nVariation mois M vs M-1 : {variation:+.1f}%")


if __name__ == '__main__':
    with sqlite3.connect(DB_PATH) as connexion:
        connexion.row_factory = sqlite3.Row

        if len(sys.argv) == 3:
            try:
                mois_arg = int(sys.argv[1])
                annee_arg = int(sys.argv[2])
            except ValueError:
                print('Usage : python rapport_mensuel.py <mois> <annee>')
                sys.exit(1)

            if not (1 <= mois_arg <= 12):
                print('Mois invalide')
                sys.exit(1)

            print(f"Génération du rapport {mois_arg:02d}/{annee_arg}...")
            rapport = faire_rapport(mois_arg, annee_arg, connexion)
            print(f"CA : {rapport['ca']:.2f} € | Commandes : {rapport['nb_commandes']}")
            afficher_tendances(analyser_tendances(connexion))

        elif len(sys.argv) == 1:
            now = datetime.now()
            faire_rapport(now.month, now.year, connexion)
            afficher_tendances(analyser_tendances(connexion))

        else:
            print('Usage : python rapport_mensuel.py [mois annee]')
            sys.exit(1)
