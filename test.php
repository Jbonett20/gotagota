<?php
echo "<h1>✅ La Gótica - Servidor funcionando</h1>";
echo "<p>PHP: " . phpversion() . "</p>";
echo "<p>Ruta: " . __DIR__ . "</p>";
echo "<p>MySQL: ";
try {
    $pdo = new PDO('mysql:host=localhost;dbname=lagotica;charset=utf8mb4', 'root', '');
    echo "✅ Conectado a BD lagotica</p>";
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM usuarios");
    $users = $stmt->fetch()['total'];
    echo "<p>Usuarios registrados: $users</p>";
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM clientes");
    $clients = $stmt->fetch()['total'];
    echo "<p>Clientes registrados: $clients</p>";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "</p>";
}
echo "<hr>";
echo "<p><a href='/misproyectos/gotagota/'>👉 Ir a La Gótica</a></p>";
