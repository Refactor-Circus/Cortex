import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from '../src/pages/virtual-servers/index.vue'
import { settle } from '@refactor-circus/atrium/testing'
import { mockPackageApi, reply, resetPackageApis } from '@refactor-circus/atrium/testing'
import { cortexCalls, mountCortexPage, ownedVirtualServer, screensApi, settingsSummary, virtualServer } from './support'
import { chooseOption, findInput, selectValues, tableCellText, tableRow } from '@refactor-circus/atrium/testing'
import { clearAtriumData, mockAtriumApi } from '@refactor-circus/atrium/testing'

/*
 * `cortex.virtual-servers` (NEX-12 AC 18): the virtual MCP servers, a page at
 * a time (`virtual-servers.index?page=`), each with its owner, its published
 * instructions version and how many of its entries went stale (`missing`).
 *
 * The owner filter follows the virtual agents' (NEX-11): unowned by default
 * (no owner params), "Any owner" (`all_owners=true`, offered when the
 * settings summary's `can_list_all_owners` is true) and a specific owner
 * (the pair). A half-named pair, or an `owner_type` with `:`, shows an error
 * and sends nothing. Servers are deleted over HTTP and MCP only, never here.
 */

const { api } = vi.hoisted(() => ({ api: vi.fn() }))

mockAtriumApi(api)

describe('cortex.virtual-servers', () => {
  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    api.mockImplementation(screensApi)
  })

  afterEach(() => {
    resetPackageApis()
    vi.restoreAllMocks()
  })

  it('loads the servers, with the screen\'s extensions', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [virtualServer] } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers')

    expect(cortexCalls('GET', '/virtual-servers')[0]?.query).toEqual({ page: '1' })
    expect(api).toHaveBeenCalledWith('/screens/cortex.virtual-servers', { query: { record: undefined, tab: undefined } })
    expect(wrapper.find('[data-testid="cortex-server-support-desk"]').text()).toContain('Support desk')
    expect(wrapper.find('[data-testid="cortex-server-support-desk"]').attributes('href')).toBe('/cortex/virtual-servers/support-desk')
    expect(tableCellText(tableRow(wrapper, 'cortex-server-support-desk'), 'Instructions')).toBe('v2')
    expect(tableRow(wrapper, 'cortex-server-support-desk').find('[data-testid="cortex-server-missing"]').exists()).toBe(false)
  })

  it('offers a new server and no delete', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [virtualServer] } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers')

    expect(wrapper.find('[data-testid="cortex-new-server"]').attributes('href')).toBe('/cortex/virtual-servers/create')
    expect(wrapper.find('[data-testid="cortex-delete-support-desk"]').exists()).toBe(false)
  })

  it('shows the empty state', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [] } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers')

    expect(wrapper.find('[data-testid="cortex-empty"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-virtual-servers"]').exists()).toBe(false)
  })

  it('sends the page it is on', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [virtualServer], meta: { current_page: 2, last_page: 3 } } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers?page=2')

    expect(cortexCalls('GET', '/virtual-servers')[0]?.query).toEqual({ page: '2' })
    expect(wrapper.find('[data-testid="cortex-pages"]').text()).toContain('2')
  })

  it('marks a server with stale entries, counting them across its lists', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [ownedVirtualServer] } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers?owners=all')

    expect(tableRow(wrapper, 'cortex-server-support-desk@workspace:12').find('[data-testid="cortex-server-missing"]').text()).toContain('2')
  })

  it('shows each server\'s owner, blank when unowned', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [virtualServer, ownedVirtualServer] } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers?owners=all')

    expect(tableCellText(tableRow(wrapper, 'cortex-server-support-desk@workspace:12'), 'Owner')).toBe('workspace:12')
    expect(tableCellText(tableRow(wrapper, 'cortex-server-support-desk'), 'Owner')).toBe('')
    expect(wrapper.find('[data-testid="cortex-server-support-desk@workspace:12"]').attributes('href'))
      .toBe('/cortex/virtual-servers/support-desk?owner_type=workspace&owner_id=12')
  })

  it('lists the unowned servers by default, with no owner params, and offers no "Any owner" without can_list_all_owners', async () => {
    mockPackageApi('cortex', {
      'GET /virtual-servers': { data: [virtualServer] } as never,
      'GET /settings-summary': { data: settingsSummary } as never
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers')

    expect(cortexCalls('GET', '/virtual-servers')[0]?.query).toEqual({ page: '1' })
    expect(selectValues(wrapper, 'cortex-owner-mode')).toEqual(['unowned', 'owner'])
  })

  it('sends all_owners=true for "Any owner", offered when can_list_all_owners is true', async () => {
    mockPackageApi('cortex', {
      'GET /virtual-servers': { data: [virtualServer, ownedVirtualServer] } as never,
      'GET /settings-summary': { data: { ...settingsSummary, can_list_all_owners: true } } as never
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers')
    expect(selectValues(wrapper, 'cortex-owner-mode')).toEqual(['unowned', 'all', 'owner'])

    await chooseOption(wrapper, 'cortex-owner-mode', 'all')
    await settle()

    expect(cortexCalls('GET', '/virtual-servers').at(-1)?.query).toEqual({ page: '1', all_owners: 'true' })
  })

  it('sends a specific owner\'s pair', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [ownedVirtualServer] } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers')
    await chooseOption(wrapper, 'cortex-owner-mode', 'owner')
    await findInput(wrapper, 'cortex-owner-type').setValue('workspace')
    await findInput(wrapper, 'cortex-owner-id').setValue('12')
    await wrapper.find('[data-testid="cortex-owner-filter"]').trigger('submit')
    await settle()

    expect(cortexCalls('GET', '/virtual-servers').at(-1)?.query).toEqual({ page: '1', owner_type: 'workspace', owner_id: '12' })
  })

  it('sends the pair of the route query', async () => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [ownedVirtualServer] } as never })

    await mountCortexPage(Page, '/cortex/virtual-servers?owner_type=workspace&owner_id=12')

    expect(cortexCalls('GET', '/virtual-servers')[0]?.query).toEqual({ page: '1', owner_type: 'workspace', owner_id: '12' })
  })

  it.each([
    ['a half-named pair', '?owner_type=workspace'],
    ['an owner id alone', '?owner_id=12'],
    ['an owner type with a colon', '?owner_type=work:space&owner_id=12']
  ])('shows an error and sends nothing for %s', async (_, query) => {
    mockPackageApi('cortex', { 'GET /virtual-servers': { data: [ownedVirtualServer] } as never })

    const wrapper = await mountCortexPage(Page, `/cortex/virtual-servers${query}`)

    expect(wrapper.find('[data-testid="cortex-invalid-owner"]').exists()).toBe(true)
    expect(cortexCalls('GET', '/virtual-servers')).toEqual([])
  })

  it.each([
    [403, 'atrium-no-access'],
    [404, 'cortex-not-found'],
    [422, 'atrium-error-card']
  ])('shows the error state when the server refuses the list with a %i', async (code, testid) => {
    mockPackageApi('cortex', { 'GET /virtual-servers': reply(code, { message: 'Refused.' }) })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-servers?owner_type=workspace&owner_id=12')

    expect(cortexCalls('GET', '/virtual-servers')).toHaveLength(1)
    expect(wrapper.find(`[data-testid="${testid}"]`).exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-virtual-servers"]').exists()).toBe(false)
  })
})
