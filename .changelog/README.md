# Changelog fragments

To avoid merge conflicts in `CHANGELOG.md`, functional changes can add a small
file to this directory instead of editing `CHANGELOG.md` directly. During the
transition period, direct entries under `[Unreleased]` in `CHANGELOG.md` are
also still accepted; both are merged into `CHANGELOG.md` when a release is
prepared.

## Adding an entry

Create `.changelog/<short-name>.<type>.md`. The short name uses lowercase
letters, digits and hyphens; pick something specific to your change. A pull
request that needs entries of several types adds one file per type.

| Type         | Heading in `CHANGELOG.md`       |
| ------------ | ------------------------------- |
| `bc-break`   | Backward Compatibility Breaks   |
| `added`      | Added                           |
| `changed`    | Changed                         |
| `deprecated` | Deprecated                      |
| `removed`    | Removed                         |
| `fixed`      | Fixed                           |
| `security`   | Security                        |

The file contains the bullet exactly as it should appear in the changelog. For
example, `.changelog/has-parent-inner-hits.added.md`:

```markdown
* Added `HasParent::setInnerHits()` for retrieving matching parent documents [#2340](https://github.com/ruflin/Elastica/pull/2340).
```

Link the pull request or issue. If you don't know the number yet, add the link
once the pull request is open; preparing a release fails on entries without one.

The unit tests check file names and format (`php .changelog/release.php --check`).

## Preparing a release

`make docker-changelog VERSION=X.Y.Z` writes the release section to
`CHANGELOG.md` and deletes the fragments. Entries that are still listed under
`[Unreleased]` in `CHANGELOG.md` are included. See
[Releasing](../CONTRIBUTING.md#releasing) for the full process.
