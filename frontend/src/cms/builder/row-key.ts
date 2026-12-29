const keys = new WeakMap<object, number>()
let nextKey = 1

/**
 * A stable `v-for` key for an editable row, so removing or adding a row keeps the typed values with their row
 * (an index key would shift them). The key lives as long as the row object does.
 */
export function rowKey(row: object): number {
  let key = keys.get(row)
  if (key === undefined) {
    key = nextKey++
    keys.set(row, key)
  }
  return key
}
