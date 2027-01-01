# Contributing

Faults, ideas and pull requests are welcome.

## Pull requests

1. Create a branch from `main` and keep to one topic.
2. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). All checks of `moodle-plugin-ci` must pass without warnings.
3. Add tests. Rebuild `amd/build` with the Grunt of Moodle after changes in `amd/src`.
4. Add a line to `CHANGELOG.md`.

The [test plan](docs/TEST_PLAN.md) describes the cases to try by hand and the script that creates realistic data. Add a case for each new feature and each fixed fault.

## Changes to the simulation

Data are not stored. They are drawn again from the seed of an attempt, so any change to the order of random numbers changes the data of students who have already answered. The tests with fixed numbers fail in this case. Such a change needs a new `VERSION` in `classes/local/engine/simulator.php`, with the old way kept for old attempts.

## Running the tests

The JavaScript tests need Node.js 22.15 or later and nothing else. They run in the folder of the plugin:

```bash
node --test 'tests/js/*.test.mjs'
```

The others run from the Moodle root, after setting up [PHPUnit](https://moodledev.io/general/development/tools/phpunit) and [Behat](https://moodledev.io/general/development/tools/behat):

```bash
vendor/bin/phpunit --testsuite qtype_studylab_testsuite
php admin/tool/behat/cli/run.php --tags=@qtype_studylab
```

## New templates

A template is a JSON file in `library/`. The tests check that a careful plan within the budget gets full marks, and that a careless one does not. Use neutral topics, and write texts that somebody without knowledge of statistics understands at once.
