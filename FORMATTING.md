# Formatage du code PSR-12

Ce projet utilise PHP CS Fixer pour maintenir la conformité avec la norme PSR-12.

## Installation

Installez PHP CS Fixer en tant que dépendance de développement :

```bash
composer install --dev
```

## Utilisation

### Vérifier le formatage sans modifier les fichiers

```bash
composer run cs-check
```

Cette commande affiche les différences trouvées sans modifier les fichiers.

### Corriger automatiquement le formatage

```bash
composer run cs-fix
```

Cette commande corrige automatiquement tous les problèmes de formatage détectés.

### Corriger avec les règles risquées activées

```bash
composer run cs-fix-risky
```

Cette commande applique également les règles considérées comme "risquées" (comme l'ajout automatique de `declare(strict_types=1)`).

## Configuration

La configuration se trouve dans le fichier `.php-cs-fixer.php` à la racine du projet.

### Règles appliquées

- **@PSR12** : Respect complet de la norme PSR-12
- **Règles supplémentaires** pour améliorer la qualité du code :
  - Syntaxe courte pour les tableaux
  - Espacement cohérent autour des opérateurs
  - Suppression des importations inutilisées
  - Ordre alphabétique des importations
  - Espacement cohérent des lignes vides
  - Documentation PHPDoc normalisée
  - Classes finales par défaut
  - Types stricts déclarés automatiquement

### Dossiers analysés

- `src/` : Code source principal
- `examples/` : Exemples et démonstrations

## Intégration dans l'IDE

Pour une meilleure expérience de développement, configurez votre IDE pour :
1. Utiliser le fichier `.php-cs-fixer.php` comme configuration
2. Formater automatiquement à la sauvegarde
3. Afficher les violations en temps réel

## Automatisation

Vous pouvez intégrer ces commandes dans :
- Pre-commit hooks Git
- Pipeline CI/CD
- Scripts de build
