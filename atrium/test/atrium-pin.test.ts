import { describe, expect, it } from 'vitest'
import manifest from '../package.json'

/*
 * The Atrium SDK pin (AC 22): `atrium/package.json` pins
 * `@refactor-circus/atrium` to the full commit hash of Atrium tag v3.1.1,
 * from the SDK's folder in the Atrium repository.
 */

const ATRIUM_V3_1_1 = '7d913400a60dd77afdc5611effae2bf142eebc09'

describe('the Atrium SDK pin', () => {
  it('pins the full v3.1.1 commit hash of the SDK folder', () => {
    const pin: string = manifest.devDependencies['@refactor-circus/atrium']
    const match = /^github:refactor-circus\/atrium#([0-9a-f]+)&path:ui\/sdk$/.exec(pin)

    expect(match?.[1]).toHaveLength(40)
    expect(match?.[1]).toBe(ATRIUM_V3_1_1)
  })
})
