3<?php
session_start();

// ---------------------------------------------------------------
// Authentification : vérification du rôle admin
// ---------------------------------------------------------------
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    die('Accès refusé');
}

// Régénération de l'ID de session pour éviter la fixation de session
// (à appeler une seule fois après la connexion ; ici en guise de garde-fou)
if (empty($_SESSION['session_started'])) {
    session_regenerate_id(true);
    $_SESSION['session_started'] = true;
}

// ---------------------------------------------------------------
// Connexion PDO via variables d'environnement
// (définir DB_HOST, DB_NAME, DB_USER, DB_PASS dans l'environnement
//  ou via un fichier .env chargé par vlucas/phpdotenv)
// ---------------------------------------------------------------
$pdo = new PDO(
    sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $_ENV['DB_HOST'] ?? 'localhost',
        $_ENV['DB_NAME'] ?? 'ma_base'
    ),
    $_ENV['DB_USER'] ?? 'utilisateur',
    $_ENV['DB_PASS'] ?? 'motdepasse',
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]
);

require_once 'Article.php';
$articleObj = new Article($pdo);

// ---------------------------------------------------------------
// Génération du token CSRF (une fois par session)
// ---------------------------------------------------------------
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ---------------------------------------------------------------
// Constantes de validation
// ---------------------------------------------------------------
const TITRE_MAX   = 255;
const CONTENU_MAX = 65535;

// ---------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------
function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Token CSRF invalide');
    }
}

// ---------------------------------------------------------------
// Traitement des actions POST (create / update / delete)
// ---------------------------------------------------------------
$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action  = $_POST['action'] ?? '';
    $id      = isset($_POST['id']) ? (int) $_POST['id'] : null;
    $titre   = trim($_POST['titre']   ?? '');
    $contenu = trim($_POST['contenu'] ?? '');

    // ---- Suppression ----
    if ($action === 'delete') {
        if ($id && $articleObj->delete($id)) {
            $success = 'Article supprimé avec succès.';
        } else {
            $errors[] = 'Impossible de supprimer cet article.';
        }

    // ---- Création / mise à jour ----
    } elseif (in_array($action, ['create', 'update'], true)) {

        // Validation
        if ($titre === '') {
            $errors[] = 'Le titre est obligatoire.';
        } elseif (mb_strlen($titre) > TITRE_MAX) {
            $errors[] = 'Le titre ne peut pas dépasser ' . TITRE_MAX . ' caractères.';
        }

        if ($contenu === '') {
            $errors[] = 'Le contenu est obligatoire.';
        } elseif (mb_strlen($contenu) > CONTENU_MAX) {
            $errors[] = 'Le contenu est trop long (max ' . CONTENU_MAX . ' caractères).';
        }

        if (empty($errors)) {
            if ($action === 'create') {
                if ($articleObj->create($titre, $contenu)) {
                    $success = 'Article créé avec succès.';
                } else {
                    $errors[] = 'Erreur lors de la création de l\'article.';
                }
            } elseif ($action === 'update') {
                if (!$id) {
                    $errors[] = 'Identifiant d\'article manquant.';
                } elseif (!$articleObj->getById($id)) {
                    $errors[] = 'Article introuvable.';
                } elseif ($articleObj->update($id, $titre, $contenu)) {
                    $success = 'Article mis à jour avec succès.';
                } else {
                    $errors[] = 'Erreur lors de la mise à jour de l\'article.';
                }
            }
        }
    }
}

// ---------------------------------------------------------------
// Données pour l'affichage
// ---------------------------------------------------------------
$articles    = $articleObj->getAll();
$editArticle = null;

if (isset($_GET['edit'])) {
    $editArticle = $articleObj->getById((int) $_GET['edit']);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des articles</title>
</head>
<body>

<h1>Gestion des articles</h1>

<?php if ($success): ?>
    <p style="color: green;"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<?php if ($errors): ?>
    <ul style="color: red;">
        <?php foreach ($errors as $error): ?>
            <li><?= htmlspecialchars($error) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<!-- ============================================================
     Formulaire de création / mise à jour
     ============================================================ -->
<form method="post" action="">
    <!-- Token CSRF -->
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

    <input type="hidden" name="action" value="<?= $editArticle ? 'update' : 'create' ?>">

    <?php if ($editArticle): ?>
        <input type="hidden" name="id" value="<?= (int) $editArticle['id'] ?>">
    <?php endif; ?>

    <label for="titre">Titre :</label><br>
    <input
        type="text"
        id="titre"
        name="titre"
        maxlength="<?= TITRE_MAX ?>"
        value="<?= $editArticle ? htmlspecialchars($editArticle['titre']) : '' ?>"
        required
    ><br><br>

    <label for="contenu">Contenu :</label><br>
    <textarea
        id="contenu"
        name="contenu"
        rows="5"
        cols="60"
        maxlength="<?= CONTENU_MAX ?>"
        required
    ><?= $editArticle ? htmlspecialchars($editArticle['contenu']) : '' ?></textarea><br><br>

    <button type="submit"><?= $editArticle ? 'Mettre à jour' : 'Créer' ?> l'article</button>

    <?php if ($editArticle): ?>
        <a href="articles.php">Annuler</a>
    <?php endif; ?>
</form>

<hr>

<!-- ============================================================
     Liste des articles
     ============================================================ -->
<h2>Liste des articles</h2>

<?php if (empty($articles)): ?>
    <p>Aucun article pour le moment.</p>
<?php else: ?>
    <ul>
        <?php foreach ($articles as $article): ?>
            <li>
                <strong><?= htmlspecialchars($article['titre']) ?></strong> —
                <a href="?edit=<?= (int) $article['id'] ?>">Modifier</a> |

                <!-- Suppression via formulaire POST + CSRF (jamais via GET) -->
                <form
                    method="post"
                    action=""
                    style="display:inline"
                    onsubmit="return confirm('Supprimer cet article ?')"
                >
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id"     value="<?= (int) $article['id'] ?>">
                    <button type="submit" style="background:none;border:none;cursor:pointer;color:red;padding:0;">
                        Supprimer
                    </button>
                </form>

                <br>
                <?= nl2br(htmlspecialchars($article['contenu'])) ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

</body>
</html>
