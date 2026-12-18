<?php
require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ]);
        } catch (PDOException $e) {
            die("Database connection failed: " . $e->getMessage());
        }
    }

    public static function getInstance() {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    public function pdo() { return $this->pdo; }

    public function query($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetchOne($sql, $params = []) {
        return $this->query($sql, $params)->fetch();
    }

    public function fetchAll($sql, $params = []) {
        return $this->query($sql, $params)->fetchAll();
    }

    public function insert($table, $data) {
        $cols = array_keys($data);
        $place = array_map(fn($c) => ":$c", $cols);
        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $place) . ")";
        $this->query($sql, $data);
        return (int)$this->pdo->lastInsertId();
    }

    public function update($table, $data, $where) {
        $set = [];
        foreach ($data as $k => $v) $set[] = "`$k` = :$k";
        $whereParts = [];
        foreach ($where as $k => $v) $whereParts[] = "`$k` = :w_$k";
        $sql = "UPDATE `$table` SET " . implode(',', $set) . " WHERE " . implode(' AND ', $whereParts);
        $params = $data;
        foreach ($where as $k => $v) $params["w_$k"] = $v;
        return $this->query($sql, $params)->rowCount();
    }

    public function delete($table, $where) {
        $parts = [];
        foreach ($where as $k => $v) $parts[] = "`$k` = :$k";
        $sql = "DELETE FROM `$table` WHERE " . implode(' AND ', $parts);
        return $this->query($sql, $where)->rowCount();
    }

    public function count($table, $where = []) {
        $sql = "SELECT COUNT(*) AS c FROM `$table`";
        $params = [];
        if (!empty($where)) {
            $parts = [];
            foreach ($where as $k => $v) { $parts[] = "`$k` = :$k"; $params[$k] = $v; }
            $sql .= " WHERE " . implode(' AND ', $parts);
        }
        return (int)($this->fetchOne($sql, $params)['c'] ?? 0);
    }
}

function db() { return Database::getInstance(); }