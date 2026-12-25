/** The numbers to show: the first, the last and those around the open one; 0 stands for a gap. */
export function pageNumbers(page: number, pages: number): number[] {
  const near = [...new Set([1, page - 1, page, page + 1, pages])].filter((n) => n >= 1 && n <= pages).sort((a, b) => a - b);
  return near.flatMap((n, i) => (i > 0 && n - near[i - 1]! > 1 ? [n - near[i - 1]! === 2 ? n - 1 : 0, n] : [n]));
}
