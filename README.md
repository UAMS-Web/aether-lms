# Aether LMS

A Statamic add-on for courses, lessons, topics and quizzes: it enrolls users, records their progress and quiz attempts, and issues certificates. It is the Statamic replacement for LearnDash on UAMS sites, tracked by [`UAMS-Web/aether-lms#18`](https://github.com/UAMS-Web/aether-lms/issues/18).

The add-on is at its starting point: it holds the service provider and an empty configuration file, and the features are planned in this repository's issues.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-lms
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-lms-config
```

## License

Not yet chosen: the license waits on the general decision from UAMS legal in [`UAMS-Web/uams-statamic#261`](https://github.com/UAMS-Web/uams-statamic/issues/261).

## Development

`composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and the `Unit` and `Integration` suites. Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). `AGENTS.md` lists the commands and the layout.

Where this repository started, and why it is the way it is, is recorded in `docs/DECISIONS.md`.
