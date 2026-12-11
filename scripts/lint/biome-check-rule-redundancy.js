#!/usr/bin/env node

/**
 * Checks for redundant Biome configuration already defined by defaults or global settings.
 *
 * (c) Pere Orga Esteve <pere@orga.cat>
 *
 * This source file is subject to the AGPL license that is bundled with this
 * source code in the file LICENSE.
 */

import { execFileSync } from "node:child_process";
import path from "node:path";

import config from "../../biome.json" with { type: "json" };
import schema from "../../node_modules/@biomejs/biome/configuration_schema.json" with { type: "json" };

const rootDirectory = path.join(import.meta.dirname, "../..");
const biomeBinary = path.join(rootDirectory, "node_modules/.bin/biome");

const redundancies = [];

/**
 * Extracts default values from a Biome JSON schema definition's property descriptions.
 * Biome's schema encodes defaults in descriptions as "Defaults to `value`".
 */
const extractDefaults = (definitionName) => {
  const definition = schema.$defs[definitionName];
  if (!definition?.properties) {
    return {};
  }

  const defaults = {};
  for (const [key, prop] of Object.entries(definition.properties)) {
    const description = prop.description || "";
    const match = description.match(/Defaults? to `([^`]+)`/);
    if (match) {
      const raw = match[1];
      if (raw === "true") {
        defaults[key] = true;
      } else if (raw === "false") {
        defaults[key] = false;
      } else if (/^\d+$/.test(raw)) {
        defaults[key] = Number(raw);
      } else {
        defaults[key] = raw;
      }
    }
  }

  return defaults;
};

const defaultFormatterOptions = extractDefaults("FormatterConfiguration");

// JS formatter properties that say "If unset, inherits the global setting" effectively share the
// global formatter defaults, so merge them as fallbacks for properties present in both definitions.
const jsFormatterPropertyNames = Object.keys(schema.$defs.JsFormatterConfiguration?.properties || {});
const inheritedDefaults = Object.fromEntries(
  Object.entries(defaultFormatterOptions).filter(([key]) => jsFormatterPropertyNames.includes(key)),
);
const defaultJsFormatterOptions = { ...inheritedDefaults, ...extractDefaults("JsFormatterConfiguration") };

const explainCache = new Map();

const getExplainInfo = (name) => {
  if (explainCache.has(name)) {
    return explainCache.get(name);
  }

  try {
    const output = execFileSync(biomeBinary, ["explain", name], { encoding: "utf8" });
    const isRecommended = output.includes("This rule is recommended");
    const severityMatch = output.match(/Default severity:\s*([a-z]+)/);
    const info = {
      recommended: isRecommended,
      severity: severityMatch ? severityMatch[1] : null,
    };
    explainCache.set(name, info);
    return info;
  } catch {
    explainCache.set(name, null);
    return null;
  }
};

const normalizeRuleLevel = (value) => {
  if (typeof value === "string") {
    return value;
  }
  if (typeof value === "object" && value !== null && typeof value.level === "string") {
    return value.level;
  }
  return null;
};

// 1. Check global formatter settings
for (const [key, value] of Object.entries(config.formatter || {})) {
  if (Object.hasOwn(defaultFormatterOptions, key) && value === defaultFormatterOptions[key]) {
    redundancies.push({
      item: `formatter.${key}`,
      reason: `identical to Biome default ("${value}")`,
    });
  }
}

// 2. Check JavaScript formatter settings
for (const [key, value] of Object.entries(config.javascript?.formatter || {})) {
  if (Object.hasOwn(defaultJsFormatterOptions, key) && value === defaultJsFormatterOptions[key]) {
    redundancies.push({
      item: `javascript.formatter.${key}`,
      reason: `identical to Biome default ("${value}")`,
    });
  }
}

// 3. Check global linter rules
const globalLinterRules = new Map();

for (const [groupName, rules] of Object.entries(config.linter?.rules || {})) {
  if (typeof rules !== "object" || rules === null) {
    continue;
  }

  for (const [ruleName, ruleValue] of Object.entries(rules)) {
    const level = normalizeRuleLevel(ruleValue);
    if (!level) {
      continue;
    }

    globalLinterRules.set(ruleName, { group: groupName, level, value: ruleValue });

    const info = getExplainInfo(ruleName);
    if (!info) {
      continue;
    }

    if (info.recommended && level === info.severity && typeof ruleValue === "string") {
      redundancies.push({
        item: `linter.rules.${groupName}.${ruleName}`,
        reason: `already set to "${info.severity}" by recommended preset`,
      });
    } else if (!info.recommended && level === "off" && typeof ruleValue === "string") {
      redundancies.push({
        item: `linter.rules.${groupName}.${ruleName}`,
        reason: 'already "off" by default',
      });
    }
  }
}

// 4. Check global assist actions
const globalAssistActions = new Map();

for (const [groupName, actions] of Object.entries(config.assist?.actions || {})) {
  if (typeof actions !== "object" || actions === null) {
    continue;
  }

  for (const [actionName, actionValue] of Object.entries(actions)) {
    globalAssistActions.set(actionName, { group: groupName, value: actionValue });

    const info = getExplainInfo(actionName);
    if (!info) {
      continue;
    }

    const isEnabled = actionValue === "on" || actionValue === true;
    const isDisabled = actionValue === "off" || actionValue === false;

    if (info.recommended && isEnabled) {
      redundancies.push({
        item: `assist.actions.${groupName}.${actionName}`,
        reason: 'already enabled by recommended preset (default is "on")',
      });
    } else if (!info.recommended && isDisabled) {
      redundancies.push({
        item: `assist.actions.${groupName}.${actionName}`,
        reason: 'already disabled by default (default is "off")',
      });
    }
  }
}

// 5. Check overrides redundancy against global settings and defaults
const overrides = config.overrides || [];
for (const [index, override] of overrides.entries()) {
  const label = override.includes
    ? `override #${index + 1} (${override.includes.join(", ")})`
    : `override #${index + 1}`;

  for (const [groupName, rules] of Object.entries(override.linter?.rules || {})) {
    if (typeof rules !== "object" || rules === null) {
      continue;
    }

    for (const [ruleName, ruleValue] of Object.entries(rules)) {
      const level = normalizeRuleLevel(ruleValue);
      if (!level) {
        continue;
      }

      const global = globalLinterRules.get(ruleName);
      if (global) {
        if (JSON.stringify(global.value) === JSON.stringify(ruleValue)) {
          redundancies.push({
            item: `${label}: linter.rules.${groupName}.${ruleName}`,
            reason: `redundant with global linter.rules.${global.group}.${ruleName} (${JSON.stringify(ruleValue)})`,
          });
        }
      } else {
        const info = getExplainInfo(ruleName);
        if (!info) {
          continue;
        }

        if (info.recommended && level === info.severity && typeof ruleValue === "string") {
          redundancies.push({
            item: `${label}: linter.rules.${groupName}.${ruleName}`,
            reason: `already set to "${info.severity}" by recommended preset`,
          });
        } else if (!info.recommended && level === "off" && typeof ruleValue === "string") {
          redundancies.push({
            item: `${label}: linter.rules.${groupName}.${ruleName}`,
            reason: 'already "off" by default',
          });
        }
      }
    }
  }

  for (const [groupName, actions] of Object.entries(override.assist?.actions || {})) {
    if (typeof actions !== "object" || actions === null) {
      continue;
    }

    for (const [actionName, actionValue] of Object.entries(actions)) {
      const global = globalAssistActions.get(actionName);
      if (global) {
        if (JSON.stringify(global.value) === JSON.stringify(actionValue)) {
          redundancies.push({
            item: `${label}: assist.actions.${groupName}.${actionName}`,
            reason: `redundant with global assist.actions.${global.group}.${actionName} (${JSON.stringify(actionValue)})`,
          });
        }
      } else {
        const info = getExplainInfo(actionName);
        if (!info) {
          continue;
        }

        const isEnabled = actionValue === "on" || actionValue === true;
        const isDisabled = actionValue === "off" || actionValue === false;

        if (info.recommended && isEnabled) {
          redundancies.push({
            item: `${label}: assist.actions.${groupName}.${actionName}`,
            reason: 'already enabled by recommended preset (default is "on")',
          });
        } else if (!info.recommended && isDisabled) {
          redundancies.push({
            item: `${label}: assist.actions.${groupName}.${actionName}`,
            reason: 'already disabled by default (default is "off")',
          });
        }
      }
    }
  }
}

if (redundancies.length === 0) {
  console.log("No redundant Biome configuration found");
  process.exit(0);
}

console.error(`${redundancies.length} redundant Biome configuration(s) found:`);
for (const redundancy of redundancies) {
  console.error(`- ${redundancy.item}: ${redundancy.reason}`);
}
process.exit(1);
