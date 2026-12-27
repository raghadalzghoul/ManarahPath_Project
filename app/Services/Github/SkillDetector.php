<?php

namespace App\Services\Github;

/**
 * Finds the skills a repository REALLY shows, from facts only (no AI):
 * its languages, its dependencies (package.json, composer.json, requirements.txt) and its files
 * (tsconfig.json, test files, Dockerfile, GitHub Actions, .scss...).
 */
class SkillDetector
{
    /** GitHub language → [skill, category]. Others are ignored (Makefile, Batchfile...). */
    private const LANGUAGES = [
        'TypeScript' => ['TypeScript', 'language'], 'JavaScript' => ['JavaScript', 'language'],
        'PHP' => ['PHP', 'language'], 'Python' => ['Python', 'language'], 'Java' => ['Java', 'language'],
        'C#' => ['C#', 'language'], 'C++' => ['C++', 'language'], 'C' => ['C', 'language'],
        'Go' => ['Go', 'language'], 'Kotlin' => ['Kotlin', 'language'], 'Swift' => ['Swift', 'language'],
        'Dart' => ['Dart', 'language'], 'Ruby' => ['Ruby', 'language'], 'Rust' => ['Rust', 'language'],
        'HTML' => ['HTML', 'language'], 'CSS' => ['CSS', 'language'], 'SCSS' => ['Sass', 'tool'],
        'Sass' => ['Sass', 'tool'], 'Less' => ['LESS', 'tool'], 'Vue' => ['Vue.js', 'framework'],
        'Svelte' => ['Svelte', 'framework'], 'Jupyter Notebook' => ['Jupyter', 'tool'],
        'Dockerfile' => ['Docker', 'tool'], 'Shell' => ['Shell scripting', 'tool'], 'PLpgSQL' => ['PostgreSQL', 'database'],
    ];

    /** npm package → [skill, category] */
    private const NPM = [
        'react' => ['React', 'framework'], 'next' => ['Next.js', 'framework'], 'vue' => ['Vue.js', 'framework'],
        '@angular/core' => ['Angular', 'framework'], 'svelte' => ['Svelte', 'framework'],
        'react-native' => ['React Native', 'framework'], 'electron' => ['Electron', 'framework'],
        'express' => ['Express', 'framework'], '@nestjs/core' => ['NestJS', 'framework'],
        'typescript' => ['TypeScript', 'language'],
        'vitest' => ['Vitest', 'testing'], 'jest' => ['Jest', 'testing'],
        '@testing-library/react' => ['React Testing Library', 'testing'], 'cypress' => ['Cypress', 'testing'],
        '@playwright/test' => ['Playwright', 'testing'], 'mocha' => ['Mocha', 'testing'],
        'tailwindcss' => ['Tailwind CSS', 'framework'], 'bootstrap' => ['Bootstrap', 'framework'],
        'sass' => ['Sass', 'tool'], 'node-sass' => ['Sass', 'tool'], 'less' => ['LESS', 'tool'],
        '@mui/material' => ['Material UI', 'framework'], 'redux' => ['Redux', 'framework'],
        '@reduxjs/toolkit' => ['Redux', 'framework'], 'react-router-dom' => ['React Router', 'framework'],
        'mongoose' => ['MongoDB', 'database'], 'mongodb' => ['MongoDB', 'database'], 'mysql' => ['MySQL', 'database'],
        'mysql2' => ['MySQL', 'database'], 'pg' => ['PostgreSQL', 'database'], 'prisma' => ['Prisma', 'database'],
        '@prisma/client' => ['Prisma', 'database'], 'sequelize' => ['Sequelize', 'database'],
        'socket.io' => ['Socket.IO', 'tool'], 'graphql' => ['GraphQL', 'tool'], 'firebase' => ['Firebase', 'tool'],
        'vite' => ['Vite', 'tool'], 'webpack' => ['Webpack', 'tool'], 'eslint' => ['ESLint', 'tool'],
        'jsonwebtoken' => ['JWT authentication', 'tool'], 'axios' => ['REST APIs', 'tool'],
        'three' => ['Three.js', 'framework'], 'chart.js' => ['Chart.js', 'tool'],
    ];

    /** Composer package → [skill, category] */
    private const COMPOSER = [
        'laravel/framework' => ['Laravel', 'framework'], 'laravel/sanctum' => ['Laravel Sanctum', 'tool'],
        'laravel/breeze' => ['Laravel Breeze', 'tool'], 'livewire/livewire' => ['Livewire', 'framework'],
        'symfony/framework-bundle' => ['Symfony', 'framework'], 'laravel/cashier' => ['Stripe payments', 'tool'],
        // PHPUnit / Pest are NOT listed: every new Laravel project has them. Real tests are found by their files.
    ];

    /** Python package → [skill, category] */
    private const PYTHON = [
        'django' => ['Django', 'framework'], 'flask' => ['Flask', 'framework'], 'fastapi' => ['FastAPI', 'framework'],
        'pandas' => ['Pandas', 'tool'], 'numpy' => ['NumPy', 'tool'], 'scikit-learn' => ['scikit-learn', 'tool'],
        'tensorflow' => ['TensorFlow', 'framework'], 'torch' => ['PyTorch', 'framework'], 'pytest' => ['pytest', 'testing'],
        'sqlalchemy' => ['SQLAlchemy', 'database'],
    ];

    /** Test files that come with a new project and prove nothing (Laravel, Create React App). */
    private const DEFAULT_TESTS = '#(^|/)(ExampleTest\.php|TestCase\.php|CreatesApplication\.php|App\.test\.jsx?|setupTests\.[jt]s|Pest\.php)$#i';

    /**
     * @param  array  $languages  ["TypeScript" => bytes]
     * @param  array  $files  every file path
     * @param  array  $manifests  path => text of package.json / composer.json / requirements.txt
     * @return array<string, array{skill: string, category: string, summary: string, path: ?string}>  by skill
     */
    public function detect(array $languages, array $files, array $manifests): array
    {
        $found = [];
        $add = function (string $skill, string $category, string $summary, ?string $path = null) use (&$found) {
            $found[$skill] ??= ['skill' => $skill, 'category' => $category, 'summary' => $summary, 'path' => $path];
        };

        // 1) Languages that are a real part of the code (not a few bytes).
        $total = max(1, array_sum($languages));
        foreach ($languages as $language => $bytes) {
            if (isset(self::LANGUAGES[$language]) && ($bytes / $total >= 0.03 || $bytes >= 5000)) {
                [$skill, $category] = self::LANGUAGES[$language];
                $add($skill, $category, sprintf('%s is %d%% of the code', $language, round(100 * $bytes / $total)));
            }
        }

        // 2) Dependencies.
        foreach ($manifests as $path => $text) {
            $name = basename($path);
            if ($name === 'package.json') {
                $json = json_decode($text, true) ?: [];
                $packages = array_keys(($json['dependencies'] ?? []) + ($json['devDependencies'] ?? []));
                $this->fromPackages($packages, self::NPM, $path, $add);
                // A server framework in package.json means Node.js on the backend.
                if ($server = array_values(array_intersect($packages, ['express', '@nestjs/core', 'fastify', 'koa', 'socket.io']))) {
                    $add('Node.js', 'framework', "Node.js backend ({$server[0]}, ".basename($path).')', $path);
                }
            } elseif ($name === 'composer.json') {
                $json = json_decode($text, true) ?: [];
                $packages = array_keys(($json['require'] ?? []) + ($json['require-dev'] ?? []));
                $this->fromPackages($packages, self::COMPOSER, $path, $add);
            } elseif ($name === 'requirements.txt') {
                $packages = array_map(fn ($line) => strtolower(trim(preg_split('/[=<>~\[;\s]/', $line)[0] ?? '')), explode("\n", $text));
                $this->fromPackages($packages, self::PYTHON, $path, $add);
            }
        }

        // 3) Files that prove a practice.
        $tests = array_values(array_filter($files, fn ($file) => (bool) preg_match('#(\.(test|spec)\.[jt]sx?$)|(__tests__/)|((^|/)tests?/.+\.(php|py|[jt]sx?)$)|(Test\.php$)|((^|/)test_[^/]+\.py$)#i', $file)
            && ! preg_match(self::DEFAULT_TESTS, $file)));
        if ($tests) {
            $add('Unit testing', 'testing', count($tests).' test file'.(count($tests) === 1 ? '' : 's').', e.g. '.basename($tests[0]), $tests[0]);
        }

        $first = fn (string $pattern) => collect($files)->first(fn ($file) => (bool) preg_match($pattern, $file));

        if ($path = $first('#(^|/)tsconfig(\.[a-z]+)?\.json$#i')) {
            $add('TypeScript', 'language', 'TypeScript configuration (tsconfig.json)', $path);
        }
        if ($path = $first('#(^|/)(Dockerfile|docker-compose\.ya?ml|compose\.ya?ml)$#i')) {
            $add('Docker', 'tool', basename($path).' in the project', $path);
        }
        if ($path = $first('#^\.github/workflows/.+\.ya?ml$#i')) {
            $add('GitHub Actions (CI/CD)', 'tool', 'A GitHub Actions workflow', $path);
        }
        if ($path = $first('#\.(scss|sass)$#i')) {
            $add('Sass', 'tool', 'Sass/SCSS style files', $path);
        }
        if ($path = $first('#\.less$#i')) {
            $add('LESS', 'tool', 'LESS style files', $path);
        }
        if ($path = $first('#\.sql$#i')) {
            $add('SQL', 'database', 'SQL files', $path);
        }

        return $found;
    }

    private function fromPackages(array $packages, array $map, string $path, callable $add): void
    {
        foreach ($packages as $package) {
            if (isset($map[$package])) {
                [$skill, $category] = $map[$package];
                $add($skill, $category, "Uses {$package} (".basename($path).')', $path);
            }
        }
    }
}
