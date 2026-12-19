# Releases: how a change becomes a version

For everyone who touches this repository: outside contributors, maintainers and coding agents. End users will get the plugin from wordpress.org and never need this page. The short, enforceable version of these rules is in [`AGENTS.md`](../AGENTS.md).

## Where it stands

DiluxOne Users+ is at **1.0.0 and has not been published**. wordpress.org approved the plugin on 4 October 2026, so the SVN repository exists and is empty; there is no release tag and no release yet, and `readme.txt` holds 1.0.0 with the line `Unreleased.` until the maintainer decides to publish (below). The three version markers are already at `1.0.0`: the `Version:` header and the `DILUXONE_USERS_VERSION` constant in `diluxone-users.php`, and `Stable tag:` in `readme.txt`, whose changelog has one entry, `= 1.0.0 =`.

Two things change how releases work, and this page says which rule applies when:

1. **The move** of the repository to the DiluxOne organisation, where it takes the shared workflows every DiluxOne plugin uses.
2. **The approval** of the plugin by the wordpress.org Plugin Review team, which creates the SVN repository a release is published to.

Both have happened: the repository is in DiluxOne and the approval arrived on 4 October 2026. [The first submission](#the-first-submission) stays as the record of how it was obtained; what applies now starts at [When the approval arrives](#when-the-approval-arrives).

## Versions

[Semantic Versioning](https://semver.org/) for the plugin's public version: a fix is a patch (1.0.0 → 1.0.1), new functionality a minor (1.0.0 → 1.1.0), a breaking change a major (1.0.0 → 2.0.0). Changes that do not reach users (docs, tests, CI, tooling) release nothing on their own; `.distignore` keeps them out of what ships.

No pull request moves the version markers. They sit at `1.0.0` until it is published; from then on the version is computed from labels (below) and stamped by the release job.

## The first submission

The first version was not published by a tag. The maintainer uploaded a zip, the Plugin Review team read the code, and their approval (4 October 2026) created the plugin's SVN repository. This is what was done, kept as the record:

1. **Everything green on `main`**: `make check`, `make test-unit-min`, `make env-multisite && make test-integration`, `make test-e2e`, `make test-e2e-network`, `make i18n-check` and `make plugin-check` with no errors. Plugin Check is the tool the review team runs.
2. **Build the zip from a clean checkout of `main`**, not from a working tree with local changes, so what is reviewed is what is in the repository:
   ```bash
   make zip   # build/diluxone-users.zip, the dist under the slug
   ```
3. **Upload it** at <https://wordpress.org/plugins/developers/add/>. Only the maintainer does this, never an agent.
4. **Answer the review.** Every point the team raises is fixed in a pull request like any other change, and the next zip is built again from `main`. Their notes are not argued away: if a point does not reproduce, the answer explains what was checked.
5. **No tags** while the review was open: there was no SVN to publish to, and a tag `X.Y.Z` is permanent.

### When the approval arrives

- **Check the slug wordpress.org assigned** before anything else. It is proposed from the plugin name, and the code assumes `diluxone-users`: the text domain must equal the slug or translate.wordpress.org's language packs never reach a site, and a slug cannot be changed once published. If it differs, stop and settle that first.
- **1.0.0 is held until the maintainer decides.** The approval arrived on 4 October 2026 and the markers are at `1.0.0`, but `readme.txt` says `Unreleased.` under `= 1.0.0 =`, so every push to `main` ends as **Not ready** and nothing waits for approval. Publishing is the flow below: the maintainer removes that line in a pull request of its own, then approves the deployment the next push to `main` asks for in the `wordpress-org` environment. A tag `1.0.0` the maintainer pushes runs the same job ([`release.yml`](../.github/workflows/release.yml)), which refuses it while the `Unreleased.` line is there and otherwise accepts it only as the version it computes. The rehearsal is over (#279): the job runs with `dry-run: false`, so every push to `main` publishes the Development build on the moving tag `dev`, and 1.0.0 still waits on the `Unreleased.` line and the approval in the environment. The SVN credentials and the release App's key are already in the `wordpress-org` environment.
- **A change a user notices adds its bullet in `changelog.d/<issue>.md`**, a file of its own, never in `readme.txt` (DiluxOne/.github#452): two pull requests never edit the same lines, and the release writes the fragments into the newest entry (`scripts/changelog-fragments.sh` in DiluxOne/.github). Until 1.0.0 is published that entry is `= 1.0.0 =`, below its `Unreleased.` line. That entry is the listing's first release: `Unreleased.`, `First public release.` and at most eight bullets naming what 1.0.0 brings, with no fragment waiting in `changelog.d/` (#240). `tests/Unit/ReadmeListingTest.php` holds it there while the entry starts with `Unreleased.`, so a fragment added before 1.0.0 is published fails `make check` until the maintainer decides how the first release takes it. Once the maintainer's pull request removes that line, the test no longer asks for the `Unreleased.` line or an empty `changelog.d/`, and later changes add their fragments as usual.

## After the approval

From then on the plugin follows the organisation's release flow, the same one [DiluxOne Offload](https://github.com/DiluxOne/diluxone-offload-wordpress/blob/main/docs/release.md) uses: the repository lives in DiluxOne, calls the shared workflows, and has the settings the organisation's [adoption guide](https://github.com/DiluxOne/.github#adopt-it-in-a-new-repository) lists.

### Who does what

| | Outside contributor | Maintainer | The pipeline |
| --- | --- | --- | --- |
| Writes the change and its changelog bullet | yes, in the pull request | yes | never |
| Decides the type of the change (`type:*` label) | no | can override with a label | the Claude review, from the diff |
| Computes the next version | no | no | yes, from the labels |
| Decides that a version is ready | no | yes, by removing one line in `readme.txt` | never |
| Approves the publication | no | yes, in the `wordpress-org` environment | never |
| Stamps, deploys, tags, creates the release | never | never | yes, after the approval |

### The flow

1. **A pull request merges into `main`**, squash-merged, labelled `type:*` by the review.
2. **The push to `main` runs the release workflow**, which computes the next version from the `type:*` labels of everything merged since the last release tag: `type:breaking` → major, `type:feat` → minor, `type:fix` or `type:perf` → patch; a maintainer's `version:major|minor|patch` label wins.
3. **A development build is published**, every time: the shipped tree stamped `<next>-dev.<N>`, as the one **Development build** pre-release in Releases (tag `dev`, replaced on every push, never "Latest"). `make dist` builds the same locally. Nobody creates, moves or deletes the tag `dev` by hand.
4. **The readme says whether the version is ready.** While the newest `= X.Y.Z =` entry of `readme.txt` starts with the line `Unreleased.`, the run ends green as **Not ready** and nothing waits for anyone.
5. **The maintainer removes the `Unreleased.` line** in a pull request that contains nothing else. That is the release decision.
6. **The maintainer approves the deployment** in the `wordpress-org` environment. Reject, and nothing happens.
7. **The job publishes**: stamps the markers in its checkout (never in the repository), commits to the wordpress.org SVN, creates the tag `X.Y.Z` and the GitHub release. `main` keeps the released version in its markers; nothing is bumped back.

### The changelog is the release switch

```
= 1.1.0 =
Unreleased.

* What changed, for the person using the site.
```

- **Write the notes as the changes merge.** A pull request that changes what a user sees adds its bullet in `changelog.d/<issue>.md`, in the same pull request; while a fragment waits, the version is held too.
- **Never remove the `Unreleased.` line as part of another change.** The pull request that removes it is the release decision, made by a maintainer.
- **After a release**, the release opens the next entry above the released one when it writes the next fragments in.

### Secrets and approval

The publication's secrets live in the repository environment `wordpress-org`, never as repository or organisation secrets: `SVN_USERNAME`, `SVN_PASSWORD` (the SVN-specific password, not the login one) and the release App's key and client id. Its required reviewers are the approval. After rotating the SVN password, the **SVN credentials check** workflow proves it without committing anything.

## Release tags are permanent

A tag `X.Y.Z` is the record of what went to every WordPress site. Two rulesets let only an administrator or the release App create one, and nobody delete or move it. So:

- **A deploy that failed before SVN** (a secret, a network error): fix the cause and re-run the job.
- **A tag on the wrong commit, or with misaligned markers**: the tag stays. Fix it in a pull request and release the next patch.
- **Never push a tag shaped like a release** (`1.2.0-rc1`, `v1.2.0`) to try something.

## Rolling back

There is no undo on wordpress.org: once a version is on the SVN, it is there. To roll back, ship `X.Y.Z+1` with the previous version's code. On the GitHub side a release and its tag can be deleted only if the SVN tag did *not* go out.

Before any release, `make release` on `main` runs the fast gates and the marker alignment locally.
