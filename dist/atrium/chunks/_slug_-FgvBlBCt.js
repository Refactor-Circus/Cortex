import { c as e, d as t, g as n, l as r, o as i, p as a, r as o } from "./cortex-DiuHYYcF.js";
import { t as s } from "./CortexLoad-IWQzuE-R.js";
import { t as c } from "./CortexOwnerCell-CpCH2Jn7.js";
import { t as l } from "./CortexPage-CaKTMx-8.js";
import { t as u } from "./CortexServerForm-DqlZhwB3.js";
import { t as d } from "./CortexVersions-BQhTYzT7.js";
import { computed as f, createBlock as p, createCommentVNode as m, createElementBlock as h, createElementVNode as g, createSlots as _, createTextVNode as v, createVNode as y, defineComponent as b, openBlock as x, shallowRef as S, toDisplayString as C, unref as w, withCtx as T } from "vue";
import { UAlert as E, UButton as D } from "@refactor-circus/atrium/ui";
import { useI18n as O } from "vue-i18n";
import { useRoute as k } from "vue-router";
// src/components/CortexServerVersions.vue
var A = /* @__PURE__ */ b({
	__name: "CortexServerVersions",
	props: { server: {} },
	emits: ["changed"],
	setup(n, { emit: i }) {
		let a = n, s = i, { t: c } = O(), l = t(), u = S([]), h = f(() => e(a.server)), g = f(() => u.value.find((e) => e.version === a.server.published_version)?.content ?? null), _ = () => h.value ? r(h.value) : void 0, v = {
			list: async () => (u.value = o(await l.GET("/virtual-servers/{server}/versions", { params: {
				path: { server: a.server.slug },
				query: {
					per_page: 100,
					...r(h.value)
				}
			} })).data, u.value),
			store: async (e) => o(await l.POST("/virtual-servers/{server}/versions", {
				params: { path: { server: a.server.slug } },
				body: {
					...e,
					...r(h.value)
				}
			})),
			publish: async (e) => o(await l.POST("/virtual-servers/{server}/versions/{version}/publish", {
				params: { path: {
					server: a.server.slug,
					version: String(e)
				} },
				body: _()
			}))
		};
		return (e, t) => w(l) ? (x(), p(d, {
			key: 0,
			api: v,
			live: w(g),
			"live-title": w(c)("cortex.virtual_servers.instructions"),
			published: n.server.published_version,
			onChanged: t[0] ||= (e) => s("changed")
		}, null, 8, [
			"live",
			"live-title",
			"published"
		])) : m("", !0);
	}
}), j = {
	key: 0,
	class: "flex flex-col gap-3"
}, M = {
	key: 0,
	class: "flex items-center gap-2 text-sm text-muted",
	"data-testid": "cortex-server-owner"
}, N = {
	class: "flex flex-wrap items-center gap-2 text-sm text-muted",
	"data-testid": "cortex-server-id"
}, P = { class: "text-xs" }, F = /* @__PURE__ */ b({
	__name: "[slug]",
	setup(e) {
		let { t } = O(), d = k(), b = f(() => String(d.params.slug)), S = f(() => i(d.query)), F = f(() => S.value.owner), { data: I, pending: L, failed: R, status: z, reload: B } = a(async (e) => S.value.invalid ? null : o(await e.GET("/virtual-servers/{server}", { params: {
			path: { server: b.value },
			query: r(F.value)
		} })).data);
		return (e, r) => {
			let i = D, a = E;
			return x(), p(l, {
				title: w(I)?.name ?? w(t)("cortex.virtual_servers.title"),
				"screen-key": "cortex.virtual-server",
				record: w(b),
				back: {
					to: "/cortex/virtual-servers",
					label: w(t)("cortex.virtual_servers.title")
				}
			}, _({
				default: T(() => [w(S).invalid ? (x(), p(a, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: w(t)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (x(), p(s, {
					key: 1,
					ready: !w(L) && w(I) !== null,
					failed: w(R),
					status: w(z)
				}, {
					default: T(() => [w(I) ? (x(), h("div", j, [
						w(I).owner_type ? (x(), h("p", M, [v(C(w(t)("cortex.owner.owner")) + " ", 1), y(c, { agent: w(I) }, null, 8, ["agent"])])) : m("", !0),
						g("p", N, [
							v(C(w(t)("cortex.virtual_servers.id")) + " ", 1),
							g("code", P, C(w(I).id), 1),
							g("span", null, C(w(t)("cortex.virtual_servers.id_hint")), 1)
						]),
						y(u, {
							server: w(I),
							onSaved: w(B)
						}, null, 8, ["server", "onSaved"]),
						y(A, {
							server: w(I),
							onChanged: w(B)
						}, null, 8, ["server", "onChanged"])
					])) : m("", !0)]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				]))]),
				_: 2
			}, [w(S).invalid ? void 0 : {
				name: "actions",
				fn: T(() => [y(i, {
					color: "neutral",
					variant: "outline",
					icon: "i-lucide-history",
					to: w(n)(w(b), w(F), "/history"),
					label: w(t)("cortex.virtual_servers.history"),
					"data-testid": "cortex-server-history"
				}, null, 8, ["to", "label"])]),
				key: "0"
			}]), 1032, [
				"title",
				"record",
				"back"
			]);
		};
	}
});
export { F as default };
