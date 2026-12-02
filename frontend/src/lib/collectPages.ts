/**
 * Appends pages 2..totalPages to the first page, fetching at most batchSize
 * pages at a time so a long list cannot open an unbounded burst of requests.
 */
export async function collectPages<T>(
  firstPage: T[],
  totalPages: number,
  fetchPage: (page: number) => Promise<T[]>,
  batchSize = 3,
): Promise<T[]> {
  const rows = [...firstPage]
  const pages: number[] = []
  for (let page = 2; page <= totalPages; page += 1) pages.push(page)
  for (let i = 0; i < pages.length; i += batchSize) {
    const batch = await Promise.all(pages.slice(i, i + batchSize).map(fetchPage))
    for (const pageRows of batch) rows.push(...pageRows)
  }
  return rows
}
