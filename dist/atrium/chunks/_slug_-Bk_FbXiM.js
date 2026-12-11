import { f as e, h as t, l as n, o as r, p as i, r as a } from "./cortex-DiuHYYcF.js";
import { t as o } from "./CortexActionError-DmjbkhnA.js";
import { t as s } from "./CortexAgentForm-bfXCmfHm.js";
import { t as c } from "./CortexLoad-IWQzuE-R.js";
import { t as l } from "./CortexOwnerCell-CpCH2Jn7.js";
import { t as u } from "./CortexPage-CaKTMx-8.js";
import { t as d } from "./CortexVersions-BQhTYzT7.js";
import { computed as f, createBlock as p, createCommentVNode as m, createElementBlock as h, createElementVNode as g, createSlots as _, createTextVNode as v, createVNode as y, defineComponent as b, openBlock as x, toDisplayString as S, unref as C, withCtx as w } from "vue";
import { UAlert as T, UButton as E } from "@refactor-circus/atrium/ui";
import { useI18n as D } from "vue-i18n";
import { useRoute as O, useRouter as k } from "vue-router";
// src/pages/virtual-agents/[slug].vue?vue&type=script&setup=true&lang.ts
var A = { class: "flex flex-col gap-3" }, j = {
	key: 0,
	class: "flex items-center gap-2 text-sm text-muted",
	"data-testid": "cortex-agent-owner"
}, M = /* @__PURE__ */ b({
	__name: "[slug]",
	setup(b) {
		let { t: M } = D(), N = O(), P = k(), F = e(), I = f(() => String(N.params.slug)), L = f(() => r(N.query)), R = f(() => L.value.owner), { client: z, data: B, pending: V, failed: H, status: U, reload: W } = i(async (e) => L.value.invalid ? null : a(await e.GET("/virtual-agents/{agent}", { params: {
			path: { agent: I.value },
			query: n(R.value)
		} })).data), G = () => R.value ? n(R.value) : void 0, K = {
			list: async () => a(await z.GET("/virtual-agents/{agent}/versions", { params: {
				path: { agent: I.value },
				query: {
					per_page: 100,
					...n(R.value)
				}
			} })).data,
			store: async (e) => a(await z.POST("/virtual-agents/{agent}/versions", {
				params: { path: { agent: I.value } },
				body: {
					...e,
					...n(R.value)
				}
			})),
			publish: async (e) => a(await z.POST("/virtual-agents/{agent}/versions/{version}/publish", {
				params: { path: {
					agent: I.value,
					version: String(e)
				} },
				body: G()
			}))
		};
		async function q() {
			z && window.confirm(M("cortex.virtual_agents.confirm_delete")) && await F.run(async () => a(await z.DELETE("/virtual-agents/{agent}", { params: {
				path: { agent: I.value },
				query: n(R.value)
			} }))) && await P.push("/cortex/virtual-agents");
		}
		return (e, n) => {
			let r = E, i = T;
			return x(), p(u, {
				title: C(B)?.name ?? C(M)("cortex.virtual_agents.title"),
				"screen-key": "cortex.virtual-agent",
				record: C(I),
				back: {
					to: "/cortex/virtual-agents",
					label: C(M)("cortex.virtual_agents.title")
				}
			}, _({
				default: w(() => [C(L).invalid ? (x(), p(i, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: C(M)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (x(), p(c, {
					key: 1,
					ready: !C(V) && C(B) !== null,
					failed: C(H),
					status: C(U)
				}, {
					default: w(() => [g("div", A, [
						C(B)?.owner_type ? (x(), h("p", j, [v(S(C(M)("cortex.owner.owner")) + " ", 1), y(l, { agent: C(B) }, null, 8, ["agent"])])) : m("", !0),
						y(o, {
							forbidden: C(F).forbidden.value,
							message: C(F).message.value
						}, null, 8, ["forbidden", "message"]),
						y(s, {
							agent: C(B),
							onSaved: C(W)
						}, null, 8, ["agent", "onSaved"]),
						y(d, {
							api: K,
							live: C(B)?.instructions ?? null,
							"live-title": C(M)("cortex.agent.prompt"),
							published: C(B)?.published_version ?? null,
							onChanged: C(W)
						}, null, 8, [
							"live",
							"live-title",
							"published",
							"onChanged"
						])
					])]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				]))]),
				_: 2
			}, [C(L).invalid ? void 0 : {
				name: "actions",
				fn: w(() => [y(r, {
					variant: "outline",
					icon: "i-lucide-play",
					to: C(t)(C(I), C(R)),
					label: C(M)("cortex.run.run"),
					"data-testid": "cortex-run-agent"
				}, null, 8, ["to", "label"]), y(r, {
					color: "error",
					variant: "outline",
					icon: "i-lucide-trash",
					label: C(M)("cortex.delete"),
					"data-testid": "cortex-delete-agent",
					onClick: q
				}, null, 8, ["label"])]),
				key: "0"
			}]), 1032, [
				"title",
				"record",
				"back"
			]);
		};
	}
});
export { M as default };
