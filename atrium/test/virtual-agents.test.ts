import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Page from '../src/pages/virtual-agents/index.vue'
import { settle } from '@refactor-circus/atrium/testing'
import { mockPackageApi, reply, resetPackageApis } from '@refactor-circus/atrium/testing'
import { confirmWith, cortexCalls, mountCortexPage, ownedAgent, screensApi, settingsSummary, virtualAgent } from './support'
import { chooseOption, findInput, selectValues, tableCellText, tableRow } from '@refactor-circus/atrium/testing'
import { clearAtriumData, mockAtriumApi } from '@refactor-circus/atrium/testing'

/*
 * `cortex.virtual-agents` (AC 55): the list pages through
 * `virtual-agents.index?page=`, and delete calls `virtual-agents.destroy`
 * after a confirmation, then reloads.
 *
 * Owners (AC 23): an owner column, and a filter: unowned by default (no
 * owner params), "Any owner" (`all_owners=true`, offered when the settings
 * summary's `can_list_all_owners` is true) and a specific owner (the pair).
 * A half-named pair, or an `owner_type` with `:`, shows an error and sends
 * nothing; a pair the server refuses shows the normal error state.
 */

const { api } = vi.hoisted(() => ({ api: vi.fn() }))

mockAtriumApi(api)

describe('cortex.virtual-agents', () => {
  beforeEach(() => {
    clearAtriumData()
    api.mockReset()
    api.mockImplementation(screensApi)
  })

  afterEach(() => {
    resetPackageApis()
    vi.restoreAllMocks()
  })

  it('loads the agents, with the screen\'s extensions', async () => {
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [virtualAgent] } })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')

    expect(cortexCalls('GET', '/virtual-agents')[0]?.query).toEqual({ page: '1' })
    expect(api).toHaveBeenCalledWith('/screens/cortex.virtual-agents', { query: { record: undefined, tab: undefined } })
    expect(wrapper.find('[data-testid="cortex-agent-triage"]').text()).toContain('Triage')
    expect(tableRow(wrapper, 'cortex-agent-triage').text()).toContain('v2')
  })

  it('sends the page it is on', async () => {
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [virtualAgent], meta: { current_page: 2, last_page: 3 } } as never })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents?page=2')

    expect(cortexCalls('GET', '/virtual-agents')[0]?.query).toEqual({ page: '2' })
    expect(wrapper.find('[data-testid="cortex-pages"]').text()).toContain('2')
  })

  it('deletes an agent after a confirmation, then reloads', async () => {
    confirmWith(true)
    mockPackageApi('cortex', {
      'GET /virtual-agents': { data: [virtualAgent] },
      'DELETE /virtual-agents/{agent}': reply(204)
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')
    await wrapper.find('[data-testid="cortex-delete-triage"]').trigger('click')
    await settle()

    const [call] = cortexCalls('DELETE', '/virtual-agents/{agent}')
    expect(call?.path).toBe('/virtual-agents/triage')
    expect(call?.body).toBeUndefined()
    expect(cortexCalls('GET', '/virtual-agents')).toHaveLength(2)
  })

  it('deletes nothing when the confirmation is declined', async () => {
    confirmWith(false)
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [virtualAgent] } })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')
    await wrapper.find('[data-testid="cortex-delete-triage"]').trigger('click')
    await settle()

    expect(cortexCalls('DELETE', '/virtual-agents/{agent}')).toEqual([])
  })

  it('shows the no-access state on a 403', async () => {
    mockPackageApi('cortex', { 'GET /virtual-agents': reply(403) })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')

    expect(wrapper.find('[data-testid="atrium-no-access"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-virtual-agents"]').exists()).toBe(false)
  })

  it('shows each agent\'s owner, blank when unowned', async () => {
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [virtualAgent, ownedAgent] } })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents?owners=all')

    expect(tableCellText(tableRow(wrapper, 'cortex-agent-triage@workspace:12'), 'Owner')).toBe('workspace:12')
    expect(tableCellText(tableRow(wrapper, 'cortex-agent-triage'), 'Owner')).toBe('')
  })

  it('lists the unowned agents by default, with no owner params, and offers no "Any owner" without can_list_all_owners', async () => {
    mockPackageApi('cortex', {
      'GET /virtual-agents': { data: [virtualAgent] },
      'GET /settings-summary': { data: settingsSummary } as never
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')

    expect(cortexCalls('GET', '/virtual-agents')[0]?.query).toEqual({ page: '1' })
    expect(selectValues(wrapper, 'cortex-owner-mode')).toEqual(['unowned', 'owner'])
  })

  it('sends all_owners=true for "Any owner", offered when can_list_all_owners is true', async () => {
    mockPackageApi('cortex', {
      'GET /virtual-agents': { data: [virtualAgent, ownedAgent] },
      'GET /settings-summary': { data: { ...settingsSummary, can_list_all_owners: true } } as never
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')
    expect(selectValues(wrapper, 'cortex-owner-mode')).toEqual(['unowned', 'all', 'owner'])

    await chooseOption(wrapper, 'cortex-owner-mode', 'all')
    await settle()

    expect(cortexCalls('GET', '/virtual-agents').at(-1)?.query).toEqual({ page: '1', all_owners: 'true' })
  })

  it('sends a specific owner\'s pair', async () => {
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [ownedAgent] } })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')
    await chooseOption(wrapper, 'cortex-owner-mode', 'owner')
    await findInput(wrapper, 'cortex-owner-type').setValue('workspace')
    await findInput(wrapper, 'cortex-owner-id').setValue('12')
    await wrapper.find('[data-testid="cortex-owner-filter"]').trigger('submit')
    await settle()

    expect(cortexCalls('GET', '/virtual-agents').at(-1)?.query).toEqual({ page: '1', owner_type: 'workspace', owner_id: '12' })
    expect(wrapper.find('[data-testid="cortex-agent-triage@workspace:12"]').attributes('href'))
      .toBe('/cortex/virtual-agents/triage?owner_type=workspace&owner_id=12')
  })

  it('sends the pair of the route query', async () => {
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [ownedAgent] } })

    await mountCortexPage(Page, '/cortex/virtual-agents?owner_type=workspace&owner_id=12')

    expect(cortexCalls('GET', '/virtual-agents')[0]?.query).toEqual({ page: '1', owner_type: 'workspace', owner_id: '12' })
  })

  it.each([
    ['a half-named pair', '?owner_type=workspace'],
    ['an owner id alone', '?owner_id=12'],
    ['an owner type with a colon', '?owner_type=work:space&owner_id=12']
  ])('shows an error and sends nothing for %s', async (_, query) => {
    mockPackageApi('cortex', { 'GET /virtual-agents': { data: [ownedAgent] } })

    const wrapper = await mountCortexPage(Page, `/cortex/virtual-agents${query}`)

    expect(wrapper.find('[data-testid="cortex-invalid-owner"]').exists()).toBe(true)
    expect(cortexCalls('GET', '/virtual-agents')).toEqual([])
  })

  it.each([
    [403, 'atrium-no-access'],
    [404, 'cortex-not-found'],
    [422, 'atrium-error-card']
  ])('shows the error state when the server refuses the pair with a %i', async (code, testid) => {
    mockPackageApi('cortex', { 'GET /virtual-agents': reply(code, { message: 'Refused.' }) })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents?owner_type=workspace&owner_id=12')

    expect(cortexCalls('GET', '/virtual-agents')).toHaveLength(1)
    expect(wrapper.find(`[data-testid="${testid}"]`).exists()).toBe(true)
    expect(wrapper.find('[data-testid="cortex-virtual-agents"]').exists()).toBe(false)
  })

  it('deletes an owned agent with its owner pair', async () => {
    confirmWith(true)
    mockPackageApi('cortex', {
      'GET /virtual-agents': { data: [ownedAgent] },
      'DELETE /virtual-agents/{agent}': reply(204)
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents?owner_type=workspace&owner_id=12')
    await wrapper.find('[data-testid="cortex-delete-triage@workspace:12"]').trigger('click')
    await settle()

    const [call] = cortexCalls('DELETE', '/virtual-agents/{agent}')
    expect(call?.path).toBe('/virtual-agents/triage')
    expect(call?.query).toEqual({ owner_type: 'workspace', owner_id: '12' })
  })

  it('shows a forbidden delete as no access', async () => {
    confirmWith(true)
    mockPackageApi('cortex', {
      'GET /virtual-agents': { data: [virtualAgent] },
      'DELETE /virtual-agents/{agent}': reply(403)
    })

    const wrapper = await mountCortexPage(Page, '/cortex/virtual-agents')
    await wrapper.find('[data-testid="cortex-delete-triage"]').trigger('click')
    await settle()

    expect(wrapper.find('[data-testid="atrium-no-access"]').exists()).toBe(true)
  })
})
