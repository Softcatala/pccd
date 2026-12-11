import assert from "node:assert";
import { readdir } from "node:fs/promises";
import path from "node:path";
import { before, describe, test } from "node:test";

const imageDirectories = [
  ["images/cobertes", "docroot/img/obres"],
  ["images/paremies", "docroot/img/imatges"],
];

/**
 * Retrieves image files from a directory, excluding hidden files.
 *
 * @param {string} directory - The directory path to read.
 * @returns {Promise<string[]>} Array of file names.
 */
const getImageFiles = async (directory) => {
  const files = await readdir(directory);
  return files.filter((file) => !file.startsWith("."));
};

/**
 * Returns the expected optimized format extension for a given source file.
 * PNG and JPEG files should have AVIF versions, GIF files should have WebP versions.
 *
 * @param {string} filename - The source file name.
 * @returns {string} The optimized format extension.
 */
const getOptimizedExtension = (filename) => {
  const extension = path.extname(filename).toLowerCase();
  return extension === ".gif" ? ".webp" : ".avif";
};

for (const [sourceDirectory, outputDirectory] of imageDirectories) {
  describe(`${sourceDirectory} → ${outputDirectory}`, () => {
    let sourceFiles;
    let outputFiles;

    before(async () => {
      const [sources, outputs] = await Promise.all([getImageFiles(sourceDirectory), getImageFiles(outputDirectory)]);
      sourceFiles = sources;
      outputFiles = new Set(outputs);
    });

    test("all original files exist in the output directory", () => {
      const missingFiles = sourceFiles.filter((file) => !outputFiles.has(file));
      assert.deepStrictEqual(missingFiles, [], `Missing files in ${outputDirectory}:\n${missingFiles.join("\n")}`);
    });

    test("all source files have optimized versions", () => {
      const missingOptimized = sourceFiles.filter((file) => {
        const baseName = path.parse(file).name;
        const optimizedFile = baseName + getOptimizedExtension(file);
        return !outputFiles.has(optimizedFile);
      });

      assert.deepStrictEqual(
        missingOptimized,
        [],
        `Missing optimized versions in ${outputDirectory}:\n${missingOptimized.join("\n")}`,
      );
    });
  });
}
