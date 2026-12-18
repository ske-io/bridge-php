# Changelog

## 0.3.0

### Breaking

- The encrypted environment file (`.env.{environment}.encrypted`) is no longer loaded. Variables of any size now go in the environment's variables, set in the dashboard or with the CLI. Before upgrading, move the variables from the encrypted file into the environment's variables and redeploy. Then delete `.env.*.encrypted` and the `LARAVEL_ENV_ENCRYPTION_KEY` variable.
