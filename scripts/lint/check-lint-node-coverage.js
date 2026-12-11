#!/usr/bin/env node

/**
 * Checks that lint-node runs every npm-based lint script.
 *
 * (c) Pere Orga Esteve <pere@orga.cat>
 *
 * This source file is subject to the AGPL license that is bundled with this
 * source code in the file LICENSE.
 */

import fs from "node:fs";
import path from "node:path";

import packageJson from "../../package.json" with { type: "json" };

const projectDirectory = path.join(import.meta.dirname, "../..");

const getPackageBinaries = (packageName) => {
  const packageFile = path.join(projectDirectory, "node_modules", packageName, "package.json");
  const packageManifest = JSON.parse(fs.readFileSync(packageFile, "utf8"));

  return typeof packageManifest.bin === "string"
    ? [packageName.split("/").pop()]
    : Object.keys(packageManifest.bin || {});
};

const dependencyNames = [
  ...Object.keys(packageJson.dependencies || {}),
  ...Object.keys(packageJson.devDependencies || {}),
];
const npmBinaries = new Set(dependencyNames.flatMap((packageName) => getPackageBinaries(packageName)));

const npmLintScripts = Object.entries(packageJson.scripts || {})
  .filter(([name, command]) => {
    if (typeof command !== "string" || !name.startsWith("lint:")) {
      return false;
    }

    const executable = command.trim().split(/\s/, 1)[0];
    return executable === "node" || npmBinaries.has(executable);
  })
  .map(([name]) => name);

const lintNodeCommands = new Set(packageJson.scripts["lint-node"].split("&&").map((command) => command.trim()));
const missingScripts = npmLintScripts.filter((script) => !lintNodeCommands.has(`npm run ${script}`));

if (missingScripts.length > 0) {
  console.error("These npm-based lint scripts are missing from lint-node:");
  for (const script of missingScripts) {
    console.error(`- ${script}`);
  }
  process.exit(1);
}

console.log(`All ${npmLintScripts.length} npm-based lint scripts run in lint-node`);
