<?php

class ProduitManager
{
    /** @param CategoryPricingStrategy[] $categoryStrategies */
    public function __construct(
        private PDO $db,
        private array $categoryStrategies,
        private ClientPricingService $clientPricing,
    ) {}

    public function calculerPrix($produit, $quantite = 1, $typeClient = 'standard')
    {
        $prix = $produit['prix'];
        foreach ($this->categoryStrategies as $strategy) {
            if ($strategy->supports($produit['categorie'])) {
                $prix = $strategy->apply($prix, $quantite);
                break;
            }
        }
        $prix = $this->clientPricing->apply($prix, $typeClient);
        return round($prix, 2);
    }

    public function getById($id)
    {
        $stmt = $this->db->prepare('SELECT * FROM produits WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function lister($cat = '', $recherche = '', $disponible = false)
    {
        $where  = ['actif = 1'];
        $params = [];
        if ($cat) {
            $where[]  = 'categorie = ?';
            $params[] = $cat;
        }
        if ($recherche) {
            $where[] = '(nom LIKE ? OR description LIKE ? OR ref LIKE ?)';
            $like    = '%' . $recherche . '%';
            $params  = array_merge($params, [$like, $like, $like]);
        }
        if ($disponible) {
            $where[] = 'stock > 0';
        }
        $stmt = $this->db->prepare(
            'SELECT * FROM produits WHERE ' . implode(' AND ', $where) . ' ORDER BY nom'
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function sauvegarder($data, $id = null)
    {
        if (empty($data['nom'])) {
            return ['ok' => false, 'msg' => 'Nom obligatoire'];
        }
        if (!is_numeric($data['prix']) || $data['prix'] < 0) {
            return ['ok' => false, 'msg' => 'Prix invalide'];
        }
        if (!is_numeric($data['stock']) || $data['stock'] < 0) {
            return ['ok' => false, 'msg' => 'Stock invalide'];
        }

        if ($id) {
            $this->db->prepare(
                'UPDATE produits SET nom=?, description=?, prix=?, stock=?,
                 categorie=?, tva=?, poids=?, actif=? WHERE id=?'
            )->execute([
                nettoyer($data['nom']), $data['description'] ?? '',
                $data['prix'], $data['stock'],
                $data['categorie'] ?? '', $data['tva'] ?? 20,
                $data['poids'] ?? 0, isset($data['actif']) ? 1 : 0,
                $id,
            ]);
        } else {
            $ref = 'PROD-' . strtoupper(substr(uniqid(), -6));
            $this->db->prepare(
                'INSERT INTO produits (ref, nom, description, prix, stock, categorie, tva, poids)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $ref, nettoyer($data['nom']), $data['description'] ?? '',
                $data['prix'], $data['stock'],
                $data['categorie'] ?? '', $data['tva'] ?? 20,
                $data['poids'] ?? 0,
            ]);
            $id = $this->db->lastInsertId();
        }
        return ['ok' => true, 'id' => $id];
    }

    public function getStockCritique()
    {
        return $this->db->query(
            'SELECT * FROM produits WHERE actif = 1 AND stock <= stock_min ORDER BY stock ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTopVentes($limit = 10)
    {
        $limit = (int) $limit;
        return $this->db->query(
            "SELECT p.*, COALESCE(SUM(cl.quantite), 0) as total_vendu
             FROM produits p
             LEFT JOIN commande_lignes cl ON cl.produit_id = p.id
             LEFT JOIN commandes c ON c.id = cl.commande_id AND c.statut != 'annulee'
             WHERE p.actif = 1
             GROUP BY p.id ORDER BY total_vendu DESC LIMIT $limit"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getMeilleurVendeur(): ?array
    {
        $row = $this->db->query(
            "SELECT p.nom, SUM(cl.quantite) as total_vendu
             FROM commande_lignes cl
             JOIN produits p ON p.id = cl.produit_id
             JOIN commandes c ON c.id = cl.commande_id
             WHERE c.statut != 'annulee'
             GROUP BY p.id ORDER BY total_vendu DESC LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
