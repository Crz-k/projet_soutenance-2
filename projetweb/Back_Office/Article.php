<?php

class Article
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->prepare('SELECT id, titre, contenu FROM articles ORDER BY id DESC');
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, titre, contenu FROM articles WHERE id = ?');
        $stmt->execute([$id]);
        $article = $stmt->fetch(PDO::FETCH_ASSOC);
        return $article ?: null;
    }

    public function create(string $titre, string $contenu): bool
    {
        $stmt = $this->pdo->prepare('INSERT INTO articles (titre, contenu) VALUES (?, ?)');
        return $stmt->execute([$titre, $contenu]);
    }

    public function update(int $id, string $titre, string $contenu): bool
    {
        $stmt = $this->pdo->prepare('UPDATE articles SET titre = ?, contenu = ? WHERE id = ?');
        return $stmt->execute([$titre, $contenu, $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM articles WHERE id = ?');
        return $stmt->execute([$id]);
    }
}