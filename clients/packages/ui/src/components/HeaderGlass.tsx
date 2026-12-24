/**
 * What a header stands on: the page passes behind it, sharp where it goes in
 * and blurred more and more towards the top, without an edge anywhere (user
 * decision 2026-12-24, as on the iPhone). Put it in a header with a z-index of
 * its own. `shown`: off while nothing has passed under the header yet. A page
 * that brings it in by itself leaves it out and sets `--ch-fade-shown` (0 to 1)
 * on a box around it.
 */
export function HeaderGlass({ shown }: { shown?: boolean }) {
  return (
    <div aria-hidden="true" className="ch-header-glass" data-shown={shown}>
      <i />
      <i />
      <i />
      <i />
    </div>
  );
}
