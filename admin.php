<?php
session_start();
require_once 'config.php';

// --- LOGICA DI LOGIN ---
$errore_login = "";
if (isset($_POST['login'])) {
    $user_input = $conn->real_escape_string($_POST['user']);
    $pass_input = $_POST['password'];

    // Cerchiamo l'utente nel database
    $res = $conn->query("SELECT * FROM utente WHERE user = '$user_input' AND stato = 'admin' LIMIT 1");
    
    if ($res->num_rows > 0) {
        $u = $res->fetch_assoc();
        // Verifichiamo la password (hashata con password_hash)
        if (password_verify($pass_input, $u['password'])) {
            $_SESSION['admin_logged'] = true;
            $_SESSION['admin_user'] = $u['user'];
            header("Location: admin.php"); exit;
        } else {
            $errore_login = "Password errata.";
        }
    } else {
        $errore_login = "Accesso negato. Solo gli admin possono entrare.";
    }
}

// --- LOGICA DI LOGOUT ---
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php"); exit;
}

// Se l'utente non è loggato, mostriamo il form di login ed interrompiamo il resto del codice
if (!isset($_SESSION['admin_logged'])): 
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Login Admin - Calendario</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="icon" href="img/logo.png" type="image/png">
    <style>
        body { background: #f8fafc; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
        .login-card { width: 100%; max-width: 400px; padding: 2rem; border-radius: 15px; background: white; box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <div class="login-card shadow border-0 text-center">
        <img src="img/logo.png" alt="Logo" style="width: 80px; margin-bottom: 1rem;">
        <h4 class="fw-bold mb-4">Area Riservata Admin</h4>
        
        <?php if($errore_login): ?>
            <div class="alert alert-danger small"><?php echo $errore_login; ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3 text-start">
                <label class="form-label small fw-bold">USERNAME</label>
                <input type="text" name="user" class="form-control" required>
            </div>
            <div class="mb-4 text-start">
                <label class="form-label small fw-bold">PASSWORD</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <button type="submit" name="login" class="btn btn-primary w-100 fw-bold py-2">Accedi</button>
        </form>
    </div>
</body>
</html>
<?php 
exit; // Blocca il resto della pagina se non loggato
endif; 

// --- DA QUI IN POI: LOGICA GESTIONE (Accessibile solo se loggato) ---

// Gestione eliminazione UTENTE via API/JS
if (isset($_GET['api_delete_user'])) {
    header('Content-Type: application/json');
    $id = intval($_GET['api_delete_user']);
    
    try {
        // Proviamo a eliminare l'utente
        if ($conn->query("DELETE FROM utente WHERE ID = $id")) {
            echo json_encode(['status' => 'success']);
        }
    } catch (mysqli_sql_exception $e) {
        // Errore 1451: l'utente ha dei log salvati a suo nome
        if ($e->getCode() == 1451) {
            echo json_encode([
                'status' => 'error', 
                'message' => 'Impossibile eliminare l\'utente: ha effettuato dei log che devono essere conservati.'
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Errore: ' . $e->getMessage()]);
        }
    }
    exit;
}

// Gestione eliminazione SEDE via API/JS
if (isset($_GET['api_delete_sede'])) {
    header('Content-Type: application/json');
    $id = intval($_GET['api_delete_sede']);
    try {
        if ($conn->query("DELETE FROM sede WHERE id = $id")) {
            echo json_encode(['status' => 'success']);
        }
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1451) {
            echo json_encode(['status' => 'error', 'message' => 'Impossibile eliminare: ci sono dati (log o utenti) collegati a questa sede.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Errore database: ' . $e->getMessage()]);
        }
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salva_utente'])) {
    $user = $conn->real_escape_string($_POST['username']);
    $pass = password_hash($_POST['password'], PASSWORD_BCRYPT);
    $id_sede = intval($_POST['id_sede']);
    $stato = $conn->real_escape_string($_POST['stato']);
    $conn->query("INSERT INTO utente (user, password, id_sede, stato) VALUES ('$user', '$pass', $id_sede, '$stato')");
    header("Location: admin.php"); exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salva_sede'])) {
    $nome_sede = $conn->real_escape_string($_POST['nome_sede']);
    $conn->query("INSERT INTO sede (nome_sede) VALUES ('$nome_sede')");
    header("Location: admin.php"); exit;
}

$utenti = $conn->query("SELECT u.*, s.nome_sede FROM utente u LEFT JOIN sede s ON u.id_sede = s.ID ORDER BY u.user ASC");
$sedi = $conn->query("SELECT * FROM sede ORDER BY nome_sede ASC");
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pannello Admin - CalendarioScarichi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="icon" href="img/logo.png" type="image/png">
    <link rel="stylesheet" href="css/admin.css">
</head>
<body>

<div class="container py-4">
    <div class="header-wrapper mb-4">
        <div class="logo-container">
            <img src="img/logo.png" alt="Logo" class="logo-img">
            <div class="brand-section">
                <h2 class="brand-title">Pannello Admin</h2>
                <span class="brand-subtitle">Bentornato, <?php echo $_SESSION['admin_user']; ?></span>
            </div>
        </div>
        <a href="?logout=1" class="btn btn-outline-danger btn-header shadow-sm">
            <span class="btn-text-long">Esci / Logout</span>
            <span class="btn-text-short">✕</span>
        </a>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-primary text-white fw-bold">Nuova Sede</div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-uppercase">Nome Sede</label>
                            <input type="text" name="nome_sede" class="form-control" placeholder="es. Magazzino A" required>
                        </div>
                        <button type="submit" name="salva_sede" class="btn btn-primary w-100 fw-bold">Aggiungi Sede</button>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white fw-bold">Elenco Sedi</div>
                <div class="list-group list-group-flush" style="max-height: 350px; overflow-y: auto;">
                    <?php while($s = $sedi->fetch_assoc()): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="fw-semibold text-secondary"><?php echo htmlspecialchars($s['nome_sede']); ?></span>
                        <button type="button" class="btn btn-sm text-danger border-0 bg-transparent" onclick="eliminaSede(<?php echo $s['id']; ?>, '<?php echo addslashes($s['nome_sede']); ?>')">✕</button>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-primary text-white fw-bold">Nuovo Utente</div>
                <div class="card-body p-4">
                    <form method="POST" class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-uppercase">Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-uppercase">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-uppercase">Sede Assegnata</label>
                            <select name="id_sede" class="form-select" required>
                                <option value="">Seleziona...</option>
                                <?php 
                                $sedi->data_seek(0);
                                while($s = $sedi->fetch_assoc()): ?>
                                    <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['nome_sede']); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-uppercase">Ruolo</label>
                            <select name="stato" class="form-select">
                                <option value="user">User</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" name="salva_utente" class="btn btn-primary px-5 shadow-sm fw-bold">Salva Utente</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="table-responsive">
                    <table class="table align-middle mb-0 table-hover">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4 small fw-bold text-uppercase">Utente</th>
                                <th class="small fw-bold text-uppercase">Sede</th>
                                <th class="small fw-bold text-uppercase">Stato</th>
                                <th class="text-end pe-4 small fw-bold text-uppercase">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($u = $utenti->fetch_assoc()): ?>
                            <tr>
                                <td class="ps-4 fw-bold"><?php echo htmlspecialchars($u['user']); ?></td>
                                <td class="text-muted"><?php echo htmlspecialchars($u['nome_sede'] ?? 'N/D'); ?></td>
                                <td>
                                    <span class="badge <?php echo $u['stato'] == 'admin' ? 'bg-dark' : 'bg-light text-dark border'; ?> rounded-pill px-3">
                                        <?php echo strtoupper($u['stato']); ?>
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                <button type="button" class="btn btn-outline-danger btn-sm rounded-circle shadow-sm" onclick="eliminaUtente(<?php echo $u['ID']; ?>, '<?php echo addslashes($u['user']); ?>')">✕</button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <footer>
    <div class="container">
        <div class="footer-container">
            <div class="copyright-text">&copy; <?php echo date("Y"); ?> &bull; Sviluppato da Caianiello Francesco</div>
            <div class="footer-links">
                <a href="https://linkedin.com/in/francesco-caianiello-065525197/" target="_blank" class="footer-link">
                    <svg viewBox="0 0 16 16" fill="currentColor"><path d="M0 1.146C0 .513.526 0 1.175 0h13.65C15.474 0 16 .513 16 1.146v13.708c0 .633-.526 1.146-1.175 1.146H1.175C.526 16 0 15.487 0 14.854zm4.943 12.248V6.169H2.542v7.225zm-1.2-8.212c.837 0 1.358-.554 1.358-1.248-.015-.709-.52-1.248-1.342-1.248S2.4 3.226 2.4 3.934c0 .694.521 1.248 1.327 1.248zm4.908 8.212V9.359c0-.216.016-.432.08-.586.173-.431.568-.878 1.232-.878.869 0 1.216.662 1.216 1.634v3.865h2.401V9.25c0-2.22-1.184-3.252-2.764-3.252-1.274 0-1.845.7-2.165 1.193v.025h-.016l.016-.025V6.169h-2.4c.03.678 0 7.225 0 7.225z"/></svg>
                    LinkedIn
                </a>
                <a href="https://github.com/kekkocaia20" target="_blank" class="footer-link">
                    <svg viewBox="0 0 16 16" fill="currentColor"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8"/></svg>
                    GitHub
                </a>
            </div>
        </div>
    </div>
</footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function eliminaSede(id, nome) {
    Swal.fire({
        title: 'Sei sicuro?',
        text: "Vuoi eliminare la sede '" + nome + "'? L'azione è irreversibile.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Sì, elimina!',
        cancelButtonText: 'Annulla'
    }).then((result) => {
        if (result.isConfirmed) {
            // Chiamata AJAX per eliminare senza ricaricare (o quasi)
            fetch('admin.php?api_delete_sede=' + id)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        Swal.fire('Eliminata!', 'La sede è stata rimossa.', 'success')
                            .then(() => location.reload()); // Ricarica per aggiornare la lista
                    } else {
                        Swal.fire({
                            title: 'Ops!',
                            text: data.message,
                            icon: 'error',
                            confirmButtonColor: '#3085d6'
                        });
                    }
                })
                .catch(error => {
                    Swal.fire('Errore', 'Qualcosa è andato storto nella richiesta.', 'error');
                });
        }
    })
}

function eliminaUtente(id, username) {
    Swal.fire({
        title: 'Eliminare utente?',
        text: "Stai per rimuovere l'accesso a '" + username + "'. Confermi?",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Sì, elimina utente',
        cancelButtonText: 'Annulla'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch('admin.php?api_delete_user=' + id)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        Swal.fire({
                            title: 'Rimosso!',
                            text: 'L\'utente è stato eliminato con successo.',
                            icon: 'success',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => location.reload());
                    } else {
                        Swal.fire({
                            title: 'Azione bloccata',
                            text: data.message,
                            icon: 'error'
                        });
                    }
                })
                .catch(error => {
                    Swal.fire('Errore', 'Impossibile completare la richiesta.', 'error');
                });
        }
    })
}
</script>
</body>
</html>