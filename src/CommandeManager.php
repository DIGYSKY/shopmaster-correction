<?php

class CommandeManager
{
    public function __construct(
        private PDO $db,
        private MailerInterface $mailer,
        private OrderCreationService $orderCreation,
        private InvoiceHtmlRenderer $invoiceRenderer,
    ) {}

    public function creerCommande($userId, $panier, $adresse, $modePaiement, $codePromo = '')
    {
        return $this->orderCreation->create($userId, $panier, $adresse, $modePaiement, $codePromo);
    }

    public function changerStatut($cmdId, $nouveauStatut, $notifier = true)
    {
        $statuts = ['en_attente','validee','en_prep','expediee','livree','annulee','remboursee'];
        if (!in_array($nouveauStatut, $statuts, true)) {
            return false;
        }

        $cmd = $this->getCommande($cmdId);
        if (!$cmd) {
            return false;
        }

        if ($cmd['statut'] === 'annulee') {
            return false;
        }
        if ($cmd['statut'] === 'livree' && $nouveauStatut !== 'remboursee') {
            return false;
        }

        if ($nouveauStatut === 'annulee' && $cmd['statut'] !== 'expediee') {
            $lignesStmt = $this->db->prepare('SELECT * FROM commande_lignes WHERE commande_id = ?');
            $lignesStmt->execute([$cmdId]);
            foreach ($lignesStmt->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
                $this->db->prepare('UPDATE produits SET stock = stock + ? WHERE id = ?')
                         ->execute([$ligne['quantite'], $ligne['produit_id']]);
            }
        }

        $extra = $nouveauStatut === 'expediee' ? ", date_envoi = datetime('now')" : '';
        $this->db->prepare("UPDATE commandes SET statut = ? $extra WHERE id = ?")
                 ->execute([$nouveauStatut, $cmdId]);

        if ($notifier) {
            $userStmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
            $userStmt->execute([$cmd['user_id']]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            $msgs = [
                'validee'    => 'Votre commande ' . $cmd['ref'] . ' a été validée.',
                'en_prep'    => 'Votre commande ' . $cmd['ref'] . ' est en cours de préparation.',
                'expediee'   => 'Votre commande ' . $cmd['ref'] . ' a été expédiée !',
                'annulee'    => 'Votre commande ' . $cmd['ref'] . ' a été annulée.',
                'remboursee' => 'Votre commande ' . $cmd['ref'] . ' a été remboursée.',
            ];

            if (isset($msgs[$nouveauStatut])) {
                $this->mailer->send(
                    $user['email'],
                    '[ShopMaster] Mise à jour commande ' . $cmd['ref'],
                    '<html><body><p>' . $msgs[$nouveauStatut] . '</p></body></html>',
                    ['Content-Type' => 'text/html; charset=UTF-8']
                );
            }
        }
        return true;
    }

    public function getCommande($id)
    {
        $stmt = $this->db->prepare('SELECT * FROM commandes WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getCommandesUser($uid, int $limit = 0)
    {
        $sql = 'SELECT * FROM commandes WHERE user_id = ? ORDER BY date_commande DESC';
        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int) $limit;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$uid]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getCommandesRecentes($uid)
    {
        $stmt = $this->db->prepare(
            'SELECT id, ref, statut, total, date_commande FROM commandes
             WHERE user_id = ? ORDER BY date_commande DESC LIMIT 5'
        );
        $stmt->execute([$uid]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getStatsUtilisateur($uid)
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) as nb, COALESCE(SUM(total), 0) as total_depense
             FROM commandes WHERE user_id = ? AND statut != 'annulee'"
        );
        $stmt->execute([$uid]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getLignes($cmdId)
    {
        $stmt = $this->db->prepare(
            "SELECT cl.*, p.nom, p.ref, p.image
             FROM commande_lignes cl
             JOIN produits p ON p.id = cl.produit_id
             WHERE cl.commande_id = ?"
        );
        $stmt->execute([$cmdId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getStats()
    {
        $caTotal = $this->db->query(
            "SELECT COALESCE(SUM(total), 0) as ca FROM commandes WHERE statut != 'annulee'"
        )->fetch()['ca'];

        $nbCommandes = $this->db->query('SELECT COUNT(*) as nb FROM commandes')->fetch()['nb'];
        $enAttente   = $this->db->query(
            "SELECT COUNT(*) as nb FROM commandes WHERE statut = 'en_attente'"
        )->fetch()['nb'];
        $caMois      = $this->db->query(
            "SELECT COALESCE(SUM(total), 0) as ca FROM commandes
             WHERE strftime('%Y-%m', date_commande) = strftime('%Y-%m', 'now')
             AND statut != 'annulee'"
        )->fetch()['ca'];

        return [
            'ca_total'     => $caTotal,
            'ca_mois'      => $caMois,
            'nb_commandes' => $nbCommandes,
            'en_attente'   => $enAttente,
        ];
    }

    public function getFactureData(int $cmdId): ?array
    {
        $cmd = $this->getCommande($cmdId);
        if (!$cmd) {
            return null;
        }
        $userStmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $userStmt->execute([$cmd['user_id']]);
        $client = $userStmt->fetch(PDO::FETCH_ASSOC);
        return [
            'commande' => $cmd,
            'lignes'   => $this->getLignes($cmdId),
            'client'   => $client,
        ];
    }

    public function genererFacture($cmdId)
    {
        $data = $this->getFactureData($cmdId);
        return $data ? $this->invoiceRenderer->render($data) : '';
    }

    public function rechercher($filtres = [])
    {
        $where  = ['1=1'];
        $params = [];
        if (!empty($filtres['statut'])) {
            $where[]  = 'c.statut = ?';
            $params[] = $filtres['statut'];
        }
        if (!empty($filtres['ref'])) {
            $where[]  = 'c.ref LIKE ?';
            $params[] = '%' . $filtres['ref'] . '%';
        }
        if (!empty($filtres['user_email'])) {
            $where[]  = 'u.email LIKE ?';
            $params[] = '%' . $filtres['user_email'] . '%';
        }
        if (!empty($filtres['date_debut'])) {
            $where[]  = 'date(c.date_commande) >= ?';
            $params[] = $filtres['date_debut'];
        }
        if (!empty($filtres['date_fin'])) {
            $where[]  = 'date(c.date_commande) <= ?';
            $params[] = $filtres['date_fin'];
        }
        $sql = 'SELECT c.*, u.nom, u.prenom, u.email
                FROM commandes c
                LEFT JOIN users u ON u.id = c.user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY c.date_commande DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
