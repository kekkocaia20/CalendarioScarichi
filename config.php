<?php
// --- CONFIGURAZIONE DATABASE ---
$host = "localhost"; 
$user = "root"; 
$pass = ""; 
$db = "calendarioscarichi";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) { 
    die("Connessione fallita: " . $conn->connect_error); 
}

?>