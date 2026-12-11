import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from '../src/pages/virtual-servers/[slug].vue'
import CreatePage from '../src/pages/virtual-servers/create.vue'
import HistoryPage from '../src/pages/virtual-servers/history.vue'
import { settle } from '@refactor-circus/atrium/testing'
import { mockPackageApi, reply, resetPackageApis, type PackageRoutes } from '@refactor-circus/atrium/testing'
import { concreteAgent, cortexCalls, mountCortexPage, ownedAgent, ownedVirtualServer, screensApi, serverVersions, tools, virtualAgent, virtualServer } from './support'
import { clearAtriumData, isChecked, mockAtriumApi, toggle, useRouter } from '@refactor-circus/atrium/testing'

/*
 * `cortex.virtual-server` (NEX-12 AC 18): one virtual server
 * (`virtual-servers.show`), its update (`virtual-servers.update`) with the
 * three lists, its stale entries (`missing`) marked, and its instructions
 * versions: list, new version and publish, any version, so an older one can
 * be re-published (`virtual-servers.versions.*`, D-108).
 * `cortex.virtual-server-create` posts a new server (`virtual-servers.store`);
 * `cortex.virtual-server-history` frames the server's history, its record
 * the server's id, which Keen's history section narrows to.
 *
 * An owned server is named by its slug and the owner pair in the route query
 * (`?owner_type=&owner_id=`), which every call sends: in the query for GET,
 * in the body for POST and PATCH.
 */

const { api } = vi.hoisted(() => ({ api: vi.fn() }))

mockAtriumApi(api)

function routes(overrides: PackageRoutes<'cortex'> = {}): PackageRoutes<'cortex'> {
  return {
    'GET /virtual-servers/{server}': { data: virtualServer } as never,
    'GET /virtual-servers/{server}/versions': { data: serverVersions },
    'GET /tools': { data: tools } as never,
    'GET /virtual-agents': { data: [virtualAgent] },
    'GET /concrete-agents': { data: [concreteAgent] } as never,
    ...overrides
  }
}

describe('cortex.virtual-server', () => {
  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    api.mockImplementation(screensApi)
  })

  afterEach(async () => {
    resetPackageApis()
    vi.restoreAllMocks()
    await useRouter().replace('/')
  })

  it('loads the server, its versions, its options and its screen with the record', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')

    expect(cortexCalls('GET', '/virtual-servers/{server}')[0]?.path).toBe('/virtual-servers/support-desk')
    expect(cortexCalls('GET', '/virtual-servers/{server}')[0]?.query).toEqual({})
    expect(cortexCalls('GET', '/virtual-servers/{server}/versions')[0]?.query).toEqual({ per_page: '100' })
    expect(cortexCalls('GET', '/tools')).toHaveLength(1)
    expect(cortexCalls('GET', '/virtual-agents')[0]?.query).toEqual({ per_page: '100' })
    expect(cortexCalls('GET', '/concrete-agents')).toHaveLength(1)
    expect(api).toHaveBeenCalledWith('/screens/cortex.virtual-server', { query: { record: 'support-desk', tab: undefined } })
    expect((wrapper.find('[data-testid="cortex-server-name"]').element as HTMLInputElement).value).toBe('Support desk')
    expect(wrapper.find('[data-testid="cortex-server-id"]').text()).toContain(virtualServer.id)
    expect(wrapper.find('[data-testid="cortex-server-missing"]').exists()).toBe(false)
  })

  it('checks the server\'s entries in its three lists', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')

    expect(isChecked(wrapper, 'cortex-server-tool-lookup-order')).toBe(true)
    expect(isChecked(wrapper, 'cortex-server-tool-create-ticket')).toBe(false)
    expect(isChecked(wrapper, 'cortex-server-agent-triage')).toBe(true)
    expect(isChecked(wrapper, 'cortex-server-concrete-support-triage')).toBe(true)
  })

  it('saves the server through virtual-servers.update, then reloads', async () => {
    mockPackageApi('cortex', routes({ 'PATCH /virtual-servers/{server}': { data: virtualServer } as never }))

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')
    await wrapper.find('[data-testid="cortex-server-name"]').setValue('Help desk')
    await toggle(wrapper, 'cortex-server-tool-create-ticket')
    await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
    await settle()

    const [call] = cortexCalls('PATCH', '/virtual-servers/{server}')
    expect(call?.path).toBe('/virtual-servers/support-desk')
    expect(call?.body).toEqual({
      name: 'Help desk',
      description: 'Support tools and agents',
      tools: ['lookup-order', 'create-ticket'],
      virtual_agents: ['triage'],
      concrete_agents: ['support-triage']
    })
    expect(cortexCalls('GET', '/virtual-servers/{server}')).toHaveLength(2)
  })

  it('shows the field errors of a 422 on update', async () => {
    mockPackageApi('cortex', routes({
      'PATCH /virtual-servers/{server}': reply(422, { message: 'Invalid.', errors: { 'concrete_agents.0': ['The name is taken by an earlier list.'] } })
    }))

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')
    await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
    await settle()

    expect(wrapper.text()).toContain('The name is taken by an earlier list.')
  })

  it('lists the instructions versions, shows the published one and marks it', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')

    expect(wrapper.find('[data-testid="cortex-version-1"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-version-2"] [data-status="published"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-live"]').text()).toBe('Serve support carefully.')
  })

  it('saves a new instructions version, published by default', async () => {
    mockPackageApi('cortex', routes({ 'POST /virtual-servers/{server}/versions': { data: serverVersions[1]! } }))

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')
    await wrapper.find('[data-testid="cortex-version-content"]').setValue('Serve support kindly.')
    await wrapper.find('[data-testid="cortex-new-version"] form').trigger('submit')
    await settle()

    const [call] = cortexCalls('POST', '/virtual-servers/{server}/versions')
    expect(call?.path).toBe('/virtual-servers/support-desk/versions')
    expect(call?.body).toEqual({ content: 'Serve support kindly.', publish: true })
    expect(cortexCalls('GET', '/virtual-servers/{server}')).toHaveLength(2)
  })

  it('re-publishes an older version', async () => {
    mockPackageApi('cortex', routes({ 'POST /virtual-servers/{server}/versions/{version}/publish': { data: { ...virtualServer, published_version: 1 } } as never }))

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')
    await wrapper.find('[data-testid="cortex-publish-1"]').trigger('click')
    await settle()

    const [call] = cortexCalls('POST', '/virtual-servers/{server}/versions/{version}/publish')
    expect(call?.path).toBe('/virtual-servers/support-desk/versions/1/publish')
    expect(call?.body).toBeUndefined()
    expect(cortexCalls('GET', '/virtual-servers/{server}')).toHaveLength(2)
  })

  it('offers no delete, and links to the server\'s history', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')

    expect(wrapper.find('[data-testid="cortex-delete-server"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="cortex-server-history"]').attributes('href')).toBe('/cortex/virtual-servers/support-desk/history')
  })

  it.each([
    [403, 'atrium-no-access'],
    [404, 'cortex-not-found']
  ])('shows the error state on a %i', async (code, testid) => {
    mockPackageApi('cortex', routes({ 'GET /virtual-servers/{server}': reply(code) }))

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')

    expect(wrapper.find(`[data-testid="${testid}"]`).exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-server-form"]').exists()).toBe(false)
  })

  describe('stale entries (missing)', () => {
    it('names the stale entries of each list', async () => {
      mockPackageApi('cortex', routes({ 'GET /virtual-servers/{server}': { data: ownedVirtualServer } as never }))

      const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk?owner_type=workspace&owner_id=12')

      expect(wrapper.find('[data-testid="cortex-server-missing"]').exists()).toBe(true)
      expect(wrapper.find('[data-testid="cortex-missing-tools"]').text()).toContain('old-tool')
      expect(wrapper.find('[data-testid="cortex-missing-virtual_agents"]').text()).toContain('01JF00000000000000000000AA')
      expect(wrapper.find('[data-testid="cortex-missing-concrete_agents"]').exists()).toBe(false)
    })

    it('keeps a stale tool checked and marked, so saving without it removes it', async () => {
      mockPackageApi('cortex', routes({
        'GET /virtual-servers/{server}': { data: ownedVirtualServer } as never,
        'PATCH /virtual-servers/{server}': { data: ownedVirtualServer } as never
      }))

      const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk?owner_type=workspace&owner_id=12')
      expect(wrapper.find('[data-testid="cortex-server-tools"]').text()).toContain('old-tool (missing)')
      expect(isChecked(wrapper, 'cortex-server-tool-old-tool')).toBe(true)

      await toggle(wrapper, 'cortex-server-tool-old-tool')
      await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
      await settle()

      expect(cortexCalls('PATCH', '/virtual-servers/{server}')[0]?.body).toMatchObject({ tools: ['lookup-order'] })
    })

    it('shows no marker when nothing is stale', async () => {
      mockPackageApi('cortex', routes())

      const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers/support-desk')

      expect(wrapper.text()).not.toContain('(missing)')
    })
  })

  describe('an owned server', () => {
    const owned = '/cortex/virtual-servers/support-desk?owner_type=workspace&owner_id=12'
    const pair = { owner_type: 'workspace', owner_id: '12' }

    function ownedRoutes(overrides: PackageRoutes<'cortex'> = {}): PackageRoutes<'cortex'> {
      return routes({ 'GET /virtual-servers/{server}': { data: ownedVirtualServer } as never, ...overrides })
    }

    it('shows the owner, and loads the server, its versions and its owner\'s agents with the pair', async () => {
      mockPackageApi('cortex', ownedRoutes({ 'GET /virtual-agents': { data: [ownedAgent] } }))

      const wrapper = await mountCortexPage(Page, owned)

      expect(cortexCalls('GET', '/virtual-servers/{server}')[0]?.query).toEqual(pair)
      expect(cortexCalls('GET', '/virtual-servers/{server}/versions')[0]?.query).toEqual({ per_page: '100', ...pair })
      expect(cortexCalls('GET', '/virtual-agents').map(call => call.query)).toContainEqual({ per_page: '100', ...pair })
      expect(wrapper.find('[data-testid="cortex-server-owner"]').text()).toContain('workspace:12')
      expect(wrapper.find('[data-testid="cortex-server-history"]').attributes('href'))
        .toBe('/cortex/virtual-servers/support-desk/history?owner_type=workspace&owner_id=12')
    })

    it('updates with the pair', async () => {
      mockPackageApi('cortex', ownedRoutes({ 'PATCH /virtual-servers/{server}': { data: ownedVirtualServer } as never }))

      const wrapper = await mountCortexPage(Page, owned)
      await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
      await settle()

      expect(cortexCalls('PATCH', '/virtual-servers/{server}')[0]?.body).toMatchObject(pair)
    })

    it('saves and publishes versions with the pair', async () => {
      mockPackageApi('cortex', ownedRoutes({
        'POST /virtual-servers/{server}/versions': { data: serverVersions[1]! },
        'POST /virtual-servers/{server}/versions/{version}/publish': { data: ownedVirtualServer } as never
      }))

      const wrapper = await mountCortexPage(Page, owned)
      await wrapper.find('[data-testid="cortex-version-content"]').setValue('Serve the workspace.')
      await wrapper.find('[data-testid="cortex-new-version"] form').trigger('submit')
      await settle()
      await wrapper.find('[data-testid="cortex-publish-1"]').trigger('click')
      await settle()

      expect(cortexCalls('POST', '/virtual-servers/{server}/versions')[0]?.body).toEqual({ content: 'Serve the workspace.', publish: true, ...pair })
      expect(cortexCalls('POST', '/virtual-servers/{server}/versions/{version}/publish')[0]?.body).toEqual(pair)
    })

    it.each([
      ['a half-named pair', '?owner_type=workspace'],
      ['an owner type with a colon', '?owner_type=work:space&owner_id=12']
    ])('shows an error and sends nothing for %s', async (_, query) => {
      mockPackageApi('cortex', ownedRoutes())

      const wrapper = await mountCortexPage(Page, `/cortex/virtual-servers/support-desk${query}`)

      expect(wrapper.find('[data-testid="cortex-invalid-owner"]').exists()).toBe(true)
      expect(cortexCalls('GET', '/virtual-servers/{server}')).toEqual([])
      expect(cortexCalls('GET', '/virtual-servers/{server}/versions')).toEqual([])
    })

    it.each([
      [403, 'atrium-no-access'],
      [404, 'cortex-not-found'],
      [422, 'atrium-error-card']
    ])('shows the error state when the server refuses the pair with a %i', async (code, testid) => {
      mockPackageApi('cortex', ownedRoutes({ 'GET /virtual-servers/{server}': reply(code, { message: 'Refused.' }) }))

      const wrapper = await mountCortexPage(Page, owned)

      expect(cortexCalls('GET', '/virtual-servers/{server}')).toHaveLength(1)
      expect(wrapper.find(`[data-testid="${testid}"]`).exists()).toBe(true)
      expect(wrapper.find('[data-testid="cortex-server-form"]').exists()).toBe(false)
    })
  })
})

describe('cortex.virtual-server-create', () => {
  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    api.mockImplementation(screensApi)
  })

  afterEach(async () => {
    resetPackageApis()
    await useRouter().replace('/')
  })

  it('loads the form\'s options and the screen', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(CreatePage, '/cortex/virtual-servers/create')

    expect(cortexCalls('GET', '/tools')).toHaveLength(1)
    expect(cortexCalls('GET', '/virtual-agents')[0]?.query).toEqual({ per_page: '100' })
    expect(cortexCalls('GET', '/concrete-agents')).toHaveLength(1)
    expect(api).toHaveBeenCalledWith('/screens/cortex.virtual-server-create', { query: { record: undefined, tab: undefined } })
    expect(wrapper.find('[data-testid="cortex-server-slug"]').exists()).toBe(true)
  })

  it('posts the new server to virtual-servers.store, then opens it', async () => {
    mockPackageApi('cortex', routes({ 'POST /virtual-servers': { data: { ...virtualServer, name: 'Refunds', slug: 'refunds' } } as never }))

    const wrapper = await mountCortexPage(CreatePage, '/cortex/virtual-servers/create')
    await wrapper.find('[data-testid="cortex-server-name"]').setValue('Refunds')
    await wrapper.find('[data-testid="cortex-server-slug"]').setValue('refunds')
    await toggle(wrapper, 'cortex-server-tool-create-ticket')
    await toggle(wrapper, 'cortex-server-agent-triage')
    await toggle(wrapper, 'cortex-server-concrete-support-triage')
    await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
    await settle()

    expect(cortexCalls('POST', '/virtual-servers')[0]?.body).toEqual({
      name: 'Refunds',
      slug: 'refunds',
      description: null,
      tools: ['create-ticket'],
      virtual_agents: ['triage'],
      concrete_agents: ['support-triage']
    })
    expect(useRouter().currentRoute.value.fullPath).toBe('/cortex/virtual-servers/refunds')
  })

  it('shows the field errors of a 422', async () => {
    mockPackageApi('cortex', routes({
      'POST /virtual-servers': reply(422, { message: 'Invalid.', errors: { 'tools.0': ['The selected tool is not offered to servers.'] } })
    }))

    const wrapper = await mountCortexPage(CreatePage, '/cortex/virtual-servers/create')
    await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
    await settle()

    expect(wrapper.text()).toContain('The selected tool is not offered to servers.')
    expect(useRouter().currentRoute.value.path).toBe('/cortex/virtual-servers/create')
  })

  it('shows a 403 as no access', async () => {
    mockPackageApi('cortex', routes({ 'POST /virtual-servers': reply(403) }))

    const wrapper = await mountCortexPage(CreatePage, '/cortex/virtual-servers/create')
    await wrapper.find('[data-testid="cortex-server-form"]').trigger('submit')
    await settle()

    expect(wrapper.find('[data-testid="atrium-no-access"]').exists()).toBe(true)
  })
})

describe('cortex.virtual-server-history', () => {
  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    api.mockImplementation(screensApi)
  })

  afterEach(async () => {
    resetPackageApis()
    await useRouter().replace('/')
  })

  it('loads the server and frames its screen with the server\'s id', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(HistoryPage, '/cortex/virtual-servers/support-desk/history')

    expect(cortexCalls('GET', '/virtual-servers/{server}')[0]?.path).toBe('/virtual-servers/support-desk')
    expect(api).toHaveBeenCalledWith('/screens/cortex.virtual-server-history', { query: { record: virtualServer.id, tab: undefined } })
    expect(wrapper.find('[data-testid="cortex-back"]').attributes('href')).toBe('/cortex/virtual-servers/support-desk')
  })

  it('loads an owned server with its pair', async () => {
    mockPackageApi('cortex', routes({ 'GET /virtual-servers/{server}': { data: ownedVirtualServer } as never }))

    await mountCortexPage(HistoryPage, '/cortex/virtual-servers/support-desk/history?owner_type=workspace&owner_id=12')

    expect(cortexCalls('GET', '/virtual-servers/{server}')[0]?.query).toEqual({ owner_type: 'workspace', owner_id: '12' })
    expect(api).toHaveBeenCalledWith('/screens/cortex.virtual-server-history', { query: { record: ownedVirtualServer.id, tab: undefined } })
  })

  it('shows an error and sends nothing for a half-named pair', async () => {
    mockPackageApi('cortex', routes())

    const wrapper = await mountCortexPage(HistoryPage, '/cortex/virtual-servers/support-desk/history?owner_type=workspace')

    expect(wrapper.find('[data-testid="cortex-invalid-owner"]').exists()).toBe(true)
    expect(cortexCalls('GET', '/virtual-servers/{server}')).toEqual([])
  })

  it('shows the no-access state on a 403', async () => {
    mockPackageApi('cortex', routes({ 'GET /virtual-servers/{server}': reply(403) }))

    const wrapper = await mountCortexPage(HistoryPage, '/cortex/virtual-servers/support-desk/history')

    expect(wrapper.find('[data-testid="atrium-no-access"]').exists()).toBe(true)
  })
})
