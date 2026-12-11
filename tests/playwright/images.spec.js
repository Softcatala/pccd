import { expect, test } from "@playwright/test";

test.describe("Homepage <picture> tag", () => {
  test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ height: 720, width: 1280 });
    await page.goto("/");
  });

  test("homepage has a <picture> element", async ({ page }) => {
    await expect(page.locator("picture")).toHaveCount(1);
  });

  test("the picture includes an AVIF file", async ({ page }) => {
    await expect(page.locator("picture source[type='image/avif']")).toHaveAttribute("srcset", /\.avif/);
  });

  test("the picture sources have the correct response headers", async ({ page }) => {
    await expect(page.locator("picture source")).not.toHaveCount(0);
    const sources = await page.locator("picture source").all();

    for (const source of sources) {
      const url = await source.getAttribute("srcset");
      const response = await page.request.get(url);
      const headers = response.headers();
      expect.soft(headers["cache-control"], url).toBe("public, max-age=31536000, immutable");
      expect.soft(headers["strict-transport-security"], url).toBe("max-age=31536000");
      if ((await source.getAttribute("type")) === "image/avif") {
        expect.soft(headers["content-type"], url).toBe("image/avif");
      }
    }
  });
});

test("homepage includes a preloaded image with type and media attributes", async ({ request }) => {
  const response = await request.get("/");
  const linkHeader = response.headers().link;

  expect(linkHeader).toMatch(
    /<[^>]+>; rel=preload; as=image; type=image\/(?:avif|webp|jpeg|png|gif); media="\(width >= \d+px\)"/,
  );
});

test.describe("SVG in <img> tags", () => {
  test.beforeEach(async ({ page }) => {
    await page.setViewportSize({ height: 720, width: 1280 });
    await page.goto("/");
  });

  test("homepage has <img> tags with SVG files", async ({ page }) => {
    await expect(page.locator('img[src$=".svg"]')).not.toHaveCount(0);
  });

  test("the server sends the correct type for SVG files", async ({ page }) => {
    const svgImages = await page.locator('img[src$=".svg"]').all();

    for (const image of svgImages) {
      const url = await image.getAttribute("src");
      const response = await page.request.get(url, {
        headers: { "Accept-Encoding": "gzip, deflate, zstd" },
      });
      expect(response.headers()["content-type"]).toMatch(/^image\/svg\+xml/);
    }
  });
});
