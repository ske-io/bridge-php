# Changelog

## Unreleased

### Fixed

- Scheduled tasks run for the minute the platform scheduled the run for, instead of the minute it happened to start in. A run that starts late or is retried no longer skips that minute's tasks or runs the next minute's. Once its minute has passed, a late run runs a sub-minute task once instead of repeating it.

## 0.3.1

### Removed

- The bridge no longer copies the environment's variables into `$_ENV` or deletes a `.env` file when the application starts. The image the platform builds already gives PHP every variable and ships no `.env`, so a deployed application sees no change.
- `Environment::all()`, `Environment::publish()` and `Environment::stripDotenv()`. `Environment::get()` stays.

## 0.3.0

### Breaking

- The encrypted environment file (`.env.{environment}.encrypted`) is no longer loaded. Variables of any size now go in the environment's variables, set in the dashboard or with the CLI. Before upgrading, move the variables from the encrypted file into the environment's variables and redeploy. Then delete `.env.*.encrypted` and the `LARAVEL_ENV_ENCRYPTION_KEY` variable.
