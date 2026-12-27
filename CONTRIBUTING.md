# Contributing

This guide explains how to work in the Event Hub repository, from setup to a merged pull request (PR).

## 1. Setup

1. Match your Git identity to your GitHub account. The email **must** be one registered to your GitHub account. Otherwise, your commits are not counted as your contributions.
   ```bash
   git config --global user.name "Full Name"
   git config --global user.email "your-github-email@example.com"
   git config --global user.email   # check the result
   ```
2. Use Git 2.42 or newer (`git --version`). This repository uses the SHA-256 hash format. Clone it as usual, because Git follows the repository's format automatically. Use Git from the terminal, because the built-in Git tools of an IDE or GitHub Desktop may use an older Git and fail.
3. Clone the repository and run the project as described in [SETUP.md](SETUP.md).
   ```bash
   git clone https://github.com/srflmr/event-hub.git
   cd event-hub
   ```

## 2. Workflow for each feature

`main` is protected: it cannot be pushed to directly, force pushed or deleted. Every change goes through a PR.

```bash
# 1. Get the latest main
git switch main
git pull

# 2. Create a new branch from main
git switch -c feature/feature-name      # other prefixes: see Branch names

# 3. Work, then commit each small change
git status
git add <file>
git commit -m "feat: add event registration form"

# 4. Push the branch to GitHub
git push -u origin feature/feature-name
```

5. Open the repository on GitHub, click **Compare & pull request**, check that the direction is `main` ← `feature/feature-name`, then create the PR. Write the title in the commit message format, for example `feat: add event registration`. A PR from a `hotfix/` branch uses `hotfix:` in its title, while its commits keep a type from section 4.
6. Wait until all checks on the PR pass. Then review the changes in the **Files changed** tab. If they are correct, click **Merge pull request** with the **Create a merge commit** option.
7. Do not delete the branch on GitHub. Branches are kept as a record of the work. Clean up only your local branch:
   ```bash
   git switch main
   git pull
   git branch -d feature/feature-name
   ```

Each member merges their own PRs. Do not merge another member's PR.

## 3. Branch names

Format: `<prefix>/<name>`. The prefix follows the main commit type of the branch.

| Prefix | Used for | Example |
| --- | --- | --- |
| `feature/` | New features | `feature/event-registration` |
| `fix/` | Bug fixes | `fix/quota-check` |
| `hotfix/` | Urgent fixes for a problem on `main` that blocks the team, such as failing tests or a security hole | `hotfix/failing-login-test` |
| `refactor/` | Cleaning up code without changing behavior, including schema changes without new features | `refactor/schema-revision` |
| `docs/` | Documentation only | `docs/setup-guide` |
| `test/` | Tests only | `test/review-policy` |
| `chore/` | Configuration, dependencies and other technical tasks | `chore/update-dependencies` |

Use lowercase English words, digits and single hyphens, with no hyphen at the end.

## 4. Commit messages

Format: `<type>: <summary>`

| Type | Used for |
| --- | --- |
| `feat` | New features |
| `fix` | Bug fixes |
| `docs` | Documentation |
| `test` | Adding or changing tests |
| `refactor` | Cleaning up code without changing behavior |
| `chore` | Configuration, dependencies and other technical tasks |

Rules:

- English, imperative mood: `add`, not `added` or `adds`.
- 72 characters or less, no period at the end.
- One commit per logical change.

Good examples:

```text
feat: add attendance code form
fix: block registration when quota is full
test: cover event policy for organizers
docs: add mailtrap step to setup guide
```

Examples to avoid: `update`, `fix bug`, `wip`, `final revisi`.

## 5. Before opening a PR

1. Merge the latest `main` into your branch:
   ```bash
   git switch main && git pull
   git switch feature/feature-name
   git merge main
   ```
2. Run the checks:
   ```bash
   php artisan test
   composer audit
   ```
3. Open the pages you changed in the browser and check that they display correctly.

## 6. Resolving conflicts

A conflict happens when you and another member change the same lines.

1. Run `git status` to see the affected files.
2. Open each file and find the `<<<<<<<`, `=======` and `>>>>>>>` markers.
3. Keep or combine the correct content, then remove the three markers.
4. Save, then run:
   ```bash
   git add <file>
   git commit
   ```

If a conflict involves another member's area, ask the team before choosing the content.

## 7. Migrations and the ERD

- Migrations must match the ERD exactly. A PR that changes a migration must say so in its description, so the ERD can be updated.
- Once a migration is merged into `main`, do not edit it. Add a new migration for later changes.

## 8. Security

- Never commit `.env`, passwords, Mailtrap credentials or API tokens.
- `.gitignore` applies only to files that have never been committed. If a secret file was committed, remove it from the repository and rotate the secret:
  ```bash
  git rm --cached <file>
  git commit -m "chore: stop tracking <file>"
  ```
- Do not add Composer packages without the team's agreement.

## 9. Using AI assistants

- Every AI assistant must follow [AGENTS.md](AGENTS.md).
- You are responsible for every change the AI makes. Read and understand the code before you commit.
- Do not paste the contents of `.env`, passwords or tokens into an AI.
- Local AI folders and files are already ignored by `.gitignore`, so they are not committed.

## 10. Common problems

| Problem | Solution |
| --- | --- |
| `rejected ... (fetch first)` when pushing | Run `git pull` on your branch, resolve any conflicts, then push again. |
| Push to `main` is rejected | This is expected, because `main` is protected. Create a new branch and open a PR. |
| Commits do not appear in the contribution graph | Your `git config user.email` differs from your GitHub account email. Match them for future commits. |
| Committed to local `main` by mistake | Run `git switch -c feature/feature-name` to move the work to a new branch, then `git switch main` and `git reset --hard origin/main`. |
