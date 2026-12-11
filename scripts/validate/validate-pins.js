#!/usr/bin/env node

/**
 * Checks that Docker image and GitHub release pins are up to date.
 *
 * Docker tags are compared by digest against a reference tag (for example,
 * `latest` or `lts`). GitHub release pins are compared against the latest
 * release tag. Pass --update to refresh stale pins.
 *
 * (c) Pere Orga Esteve <pere@orga.cat>
 *
 * This source file is subject to the AGPL license that is bundled with this
 * source code in the file LICENSE.
 */

import fs from "node:fs";
import path from "node:path";
import { parseArgs } from "node:util";

const {
  values: { update },
} = parseArgs({ options: { update: { type: "boolean" } } });
const rootDirectory = path.join(import.meta.dirname, "../..");
const filePatterns = [".docker/*Dockerfile", "docker-compose*.yml"];

const dockerRules = [
  {
    matchImages: ["alpine"],
    matchFiles: [".docker/fpm.Dockerfile"],
    referenceTag: "latest",
    pinPattern: /^\d+\.\d+$/u,
  },
  {
    matchImages: ["mariadb"],
    referenceTag: "lts",
    pinPattern: /^\d+\.\d+$/u,
  },
  {
    matchImages: ["php"],
    matchArgs: ["PHP_IMAGE_TAG"],
    referenceTag: "8.5-apache",
    pinPattern: /^\d+\.\d+-apache-[a-z]+$/u,
  },
  {
    matchImages: ["nginx"],
    referenceTag: "mainline-alpine-slim",
    pinPattern: /^\d+\.\d+-alpine-slim$/u,
  },
  {
    matchImages: ["frankenphp"],
    matchFiles: [".docker/frankenphp.Dockerfile"],
    referenceTag: "php8.5-alpine",
    pinPattern: /^\d+\.\d+-php\d+\.\d+-alpine$/u,
  },
];

const githubReleaseRules = [
  {
    owner: "mlocati",
    repo: "docker-php-extension-installer",
    pins: [
      {
        path: ".docker/dev.Dockerfile",
        line: "ARG DOCKER_PHP_EXTENSION_INSTALLER_VERSION={version}",
      },
    ],
  },
];

const versionTagPattern = /^\d/u;
const composeFilePattern = /(?:^|[/\\])(?:docker-)?compose[^/\\]*\.ya?ml$/iu;
const dockerfileNamePattern = /(?:^|[/\\])(?:Dockerfile(?:\.[^/\\]+)?|[^/\\]+\.Dockerfile|Containerfile)$/iu;
const dockerArchitecture =
  {
    arm: "arm",
    arm64: "arm64",
    ia32: "386",
    ppc64: "ppc64le",
    s390x: "s390x",
    x64: "amd64",
  }[process.arch] ?? process.arch;

const dockerDigestCache = new Map();
const githubReleaseCache = new Map();
const fileContents = new Map();
const updates = new Map();

const readFile = (file) => {
  if (!fileContents.has(file)) {
    fileContents.set(file, fs.readFileSync(file, "utf8"));
  }
  return fileContents.get(file);
};

/**
 * Expands simple glob patterns such as `.docker/*Dockerfile`.
 */
const expandFilePatterns = (patterns) => {
  const files = new Set();

  for (const pattern of patterns) {
    const absolute = path.join(rootDirectory, pattern);
    const directory = path.dirname(absolute);
    const base = path.basename(absolute);
    const starIndex = base.indexOf("*");

    if (starIndex === -1) {
      if (fs.existsSync(absolute)) {
        files.add(absolute);
      }
      continue;
    }

    const prefix = base.slice(0, starIndex);
    const suffix = base.slice(starIndex + 1);
    for (const name of fs.readdirSync(directory)) {
      if (name.startsWith(prefix) && name.endsWith(suffix)) {
        files.add(path.join(directory, name));
      }
    }
  }

  return [...files].sort();
};

const parseImageReference = (reference, offset) => {
  const trimmed = reference.trim().replace(/^["']|["']$/gu, "");
  if (!trimmed || trimmed.startsWith("$") || trimmed.includes("${")) {
    return undefined;
  }

  const withoutDigest = trimmed.split("@")[0] ?? trimmed;
  const lastSlash = withoutDigest.lastIndexOf("/");
  const lastColon = withoutDigest.lastIndexOf(":");
  if (lastColon === -1 || lastColon < lastSlash) {
    return undefined;
  }

  const image = withoutDigest.slice(0, lastColon);
  const tag = withoutDigest.slice(lastColon + 1);
  if (!image || !tag) {
    return undefined;
  }

  const start = offset + reference.indexOf(trimmed) + lastColon + 1;
  return { image, tag, start, hasDigest: trimmed !== withoutDigest };
};

/**
 * Extracts pinned image tags from `FROM` lines and `image:` lines.
 */
const scanDockerfile = (file, content) => {
  const pins = [];
  const args = new Map();

  for (const { 0: line, index } of content.matchAll(/[^\n]+/gu)) {
    const argMatch = /^\s*ARG\s+(?<name>[A-Za-z_][A-Za-z0-9_]*)=(?<value>\S+)\s*$/du.exec(line);
    if (argMatch) {
      const { name, value } = argMatch.groups;
      args.set(name, { tag: value, start: index + argMatch.indices.groups.value[0] });
      continue;
    }

    const fromMatch = /^\s*FROM(?:\s+--platform=\S+)?\s+(?<ref>\S+)(?:\s+AS\s+\S+)?\s*$/diu.exec(line);
    if (!fromMatch) {
      continue;
    }

    const { ref } = fromMatch.groups;
    const variableMatch = /^(?<image>[^:$]+):\$\{(?<arg>[A-Za-z_][A-Za-z0-9_]*)\}$/u.exec(ref);
    if (variableMatch?.groups?.image && variableMatch.groups.arg) {
      const value = args.get(variableMatch.groups.arg);
      if (value) {
        pins.push({
          file,
          image: variableMatch.groups.image,
          ...value,
          argName: variableMatch.groups.arg,
        });
      }
      continue;
    }

    const parsed = parseImageReference(ref, index + fromMatch.indices.groups.ref[0]);
    if (parsed) {
      pins.push({ file, ...parsed });
    }
  }

  return pins;
};

const scanCompose = (file, content) => {
  const pins = [];

  for (const match of content.matchAll(/^[^\S\r\n]*image:[^\S\r\n]*(?<ref>\S+)[^\S\n]*$/dgmu)) {
    const parsed = parseImageReference(match.groups.ref, match.indices.groups.ref[0]);
    if (parsed) {
      pins.push({ file, ...parsed });
    }
  }

  return pins;
};

const readPins = () => {
  const pins = [];

  for (const file of expandFilePatterns(filePatterns)) {
    const content = readFile(file);
    if (composeFilePattern.test(file)) {
      pins.push(...scanCompose(file, content));
    } else if (dockerfileNamePattern.test(file)) {
      pins.push(...scanDockerfile(file, content));
    }
  }

  return pins;
};

const imageMatches = (image, pattern) => image === pattern || image.split("/").pop() === pattern;

const ruleMatchesPin = (pin, rule) => {
  if (rule.matchFiles?.length && !rule.matchFiles.some((fragment) => pin.file.includes(fragment))) {
    return false;
  }

  if (rule.matchArgs?.length && (pin.argName === undefined || !rule.matchArgs.includes(pin.argName))) {
    return false;
  }

  if (rule.matchImages?.length && !rule.matchImages.some((pattern) => imageMatches(pin.image, pattern))) {
    return false;
  }

  return true;
};

const getRepositoryPath = (image) => {
  const repository = image.replace(/^docker\.io\//u, "");
  return repository.includes("/") ? repository : `library/${repository}`;
};

const getDigest = (tag) =>
  tag.images?.find((entry) => entry.architecture === dockerArchitecture && entry.os === "linux")?.digest ??
  tag.digest ??
  "";

const getTagDigest = (image, tag) => {
  const key = `${image}:${tag}`;
  const cached = dockerDigestCache.get(key);
  if (cached) {
    return cached;
  }

  const promise = (async () => {
    const url = `https://hub.docker.com/v2/repositories/${getRepositoryPath(image)}/tags/${encodeURIComponent(tag)}/`;
    const response = await fetch(url);
    if (update && response.status === 404) {
      return "";
    }
    if (!response.ok) {
      throw new Error(`Docker Hub returned ${response.status} for ${image}:${tag}`);
    }

    return getDigest(await response.json());
  })();

  dockerDigestCache.set(key, promise);
  return promise;
};

const findDockerTag = async (image, rule, digest) => {
  if (digest) {
    const [namespace, repository] = getRepositoryPath(image).split("/");
    let url = `https://hub.docker.com/v2/namespaces/${namespace}/repositories/${repository}/tags?page_size=100`;
    while (url) {
      const response = await fetch(url);
      if (!response.ok) {
        throw new Error(`Docker Hub returned ${response.status} when listing tags for ${image}`);
      }

      const page = await response.json();
      const candidate = page.results.find((tag) => rule.pinPattern.test(tag.name) && getDigest(tag) === digest);
      if (candidate) {
        return candidate.name;
      }
      url = page.next;
    }
  }

  throw new Error(`No version tag found matching ${image}:${rule.referenceTag}`);
};

const relativePath = (file) => path.relative(rootDirectory, file);

const formatFiles = (files) => [...files].sort().map(relativePath).join(", ");

const scheduleUpdate = (pin, tag) => {
  if (!updates.has(pin.file)) {
    updates.set(pin.file, new Map());
  }
  const fileUpdates = updates.get(pin.file);
  const previous = fileUpdates.get(pin.start);
  if (previous && previous.tag !== tag) {
    throw new Error(`Conflicting updates for ${pin.tag} in ${relativePath(pin.file)}`);
  }
  fileUpdates.set(pin.start, { start: pin.start, end: pin.start + pin.tag.length, tag });
};

const checkDockerPins = async (pins) => {
  const groups = new Map();
  const problems = [];

  for (const pin of pins) {
    if (!versionTagPattern.test(pin.tag)) {
      continue;
    }

    const rule = dockerRules.find((candidate) => ruleMatchesPin(pin, candidate));
    if (!rule) {
      problems.push(`${relativePath(pin.file)}: no reference tag configured for ${pin.image}:${pin.tag}`);
      continue;
    }

    const key = `${pin.image}:${pin.tag}|${rule.referenceTag}`;
    const group = groups.get(key);
    if (group) {
      group.pins.push(pin);
    } else {
      groups.set(key, { pins: [pin], rule });
    }
  }

  let checked = 0;
  for (const { pins: group, rule } of groups.values()) {
    const [pin] = group;
    const files = new Set(group.map((entry) => entry.file));
    try {
      const [currentDigest, referenceDigest] = await Promise.all([
        getTagDigest(pin.image, pin.tag),
        getTagDigest(pin.image, rule.referenceTag),
      ]);

      checked += 1;
      if (!currentDigest || !referenceDigest || currentDigest !== referenceDigest) {
        if (!update) {
          problems.push(
            `${pin.image}:${pin.tag} does not match ${pin.image}:${rule.referenceTag} (used in ${formatFiles(files)})`,
          );
          continue;
        }

        if (group.some((entry) => entry.hasDigest || entry.tag.includes("@"))) {
          throw new Error(`Cannot automatically update digest-pinned image ${pin.image}:${pin.tag}`);
        }

        const tag = await findDockerTag(pin.image, rule, referenceDigest);
        for (const entry of group) {
          scheduleUpdate(entry, tag);
        }
      }
    } catch (error) {
      problems.push(`${formatFiles(files)}: ${error.message}`);
    }
  }

  return { checked, problems };
};

const getLatestGithubRelease = (owner, repo) => {
  const key = `${owner}/${repo}`;
  const cached = githubReleaseCache.get(key);
  if (cached) {
    return cached;
  }

  const promise = (async () => {
    const headers = {
      "Accept": "application/vnd.github+json",
      "User-Agent": "pccd-version-check",
    };
    const token = process.env.GITHUB_TOKEN ?? process.env.GH_TOKEN;
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }

    const response = await fetch(`https://api.github.com/repos/${owner}/${repo}/releases/latest`, {
      headers,
    });
    if (!response.ok) {
      throw new Error(`GitHub returned ${response.status} for ${owner}/${repo}`);
    }

    const data = await response.json();
    if (!data.tag_name) {
      throw new Error(`No tag_name in latest release for ${owner}/${repo}`);
    }

    return data.tag_name.replace(/^v(?=\d)/u, "");
  })();

  githubReleaseCache.set(key, promise);
  return promise;
};

const escapeRegularExpression = (value) => value.replace(/[.*+?^${}()|[\]\\]/gu, "\\$&");

const githubVersionPattern = String.raw`\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?`;

const readGithubPin = (file, lineTemplate) => {
  const pattern = lineTemplate
    .split("{version}")
    .map((part) => escapeRegularExpression(part))
    .join(`(${githubVersionPattern})`);
  const match = new RegExp(String.raw`^[^\S\r\n]*${pattern}[^\S\n]*$`, "dmu").exec(readFile(file));
  if (!match?.[1]) {
    throw new Error("Could not find the pinned version");
  }

  return { file, tag: match[1], start: match.indices[1][0] };
};

const checkGithubPins = async () => {
  const problems = [];
  let checked = 0;

  for (const release of githubReleaseRules) {
    let latest;
    try {
      latest = await getLatestGithubRelease(release.owner, release.repo);
    } catch (error) {
      problems.push(`${release.owner}/${release.repo}: ${error.message}`);
      continue;
    }

    for (const pin of release.pins) {
      try {
        const current = readGithubPin(path.join(rootDirectory, pin.path), pin.line);
        checked += 1;
        if (current.tag !== latest) {
          if (update) {
            if (!new RegExp(`^${githubVersionPattern}$`, "u").test(latest)) {
              throw new Error(`Unexpected release tag ${latest} for ${release.owner}/${release.repo}`);
            }
            scheduleUpdate(current, latest);
          } else {
            problems.push(`${pin.path}: ${release.owner}/${release.repo} is ${current.tag}, latest is ${latest}`);
          }
        }
      } catch (error) {
        problems.push(`${pin.path}: ${error.message}`);
      }
    }
  }

  return { checked, problems };
};

const applyUpdates = () => {
  for (const file of updates.keys()) {
    if (fs.readFileSync(file, "utf8") !== readFile(file)) {
      throw new Error(`${relativePath(file)} changed during version validation`);
    }
  }

  for (const [file, fileUpdates] of updates) {
    let content = readFile(file);
    for (const { start, end, tag } of [...fileUpdates.values()].sort((a, b) => b.start - a.start)) {
      console.log(`${relativePath(file)}: ${content.slice(start, end)} -> ${tag}`);
      content = content.slice(0, start) + tag + content.slice(end);
    }
    fs.writeFileSync(file, content);
  }
};

const main = async () => {
  const [dockerResult, githubResult] = await Promise.all([checkDockerPins(readPins()), checkGithubPins()]);
  const problems = [...dockerResult.problems, ...githubResult.problems];
  const checked = dockerResult.checked + githubResult.checked;

  for (const problem of problems) {
    console.error(`ERROR: ${problem}`);
  }

  if (problems.length > 0) {
    console.error(`${problems.length} outdated or invalid version pin(s) found (${checked} checked).`);
    process.exitCode = 1;
    return;
  }

  if (checked === 0) {
    console.error("No version pins were checked.");
    process.exitCode = 1;
    return;
  }

  if (updates.size > 0) {
    applyUpdates();
    console.log(`Updated version pins in ${updates.size} file(s) (${checked} checked).`);
  } else {
    console.log(`All ${checked} version pins match their reference tags.`);
  }
};

await main();
