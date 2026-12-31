/** Every text by its name, for the admin and the tests. */
export function flatTexts(part: object, path = ''): Record<string, string> {
  return Object.fromEntries(
    Object.entries(part).flatMap(([key, value]) => (typeof value === 'string' ? [[path + key, value]] : Object.entries(flatTexts(value as object, `${path}${key}.`)))),
  );
}
