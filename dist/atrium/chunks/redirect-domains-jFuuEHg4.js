import { d as e, n as t, u as n } from "./cortex-BFMfjNV4.js";
import { t as r } from "./CortexActionError-DmjbkhnA.js";
import { t as i } from "./CortexLoad-IWQzuE-R.js";
import { t as a } from "./CortexPage-CaKTMx-8.js";
import { computed as o, createBlock as s, createElementBlock as c, createElementVNode as l, createTextVNode as u, createVNode as d, defineComponent as f, isRef as p, openBlock as m, ref as h, toDisplayString as g, unref as _, withCtx as v } from "vue";
import { UBadge as y, UButton as b, UCard as x, UEmpty as S, UForm as C, UFormField as w, UInput as T, UTable as E } from "@refactor-circus/atrium/ui";
import { useI18n as D } from "vue-i18n";
// src/pages/redirect-domains.vue?vue&type=script&setup=true&lang.ts
var O = { class: "flex flex-col gap-4" }, k = { class: "font-medium" }, A = ["data-testid"], j = { key: 0 }, M = { class: "text-xs text-muted" }, N = /* @__PURE__ */ f({
	__name: "redirect-domains",
	setup(f) {
		let { t: N } = D(), P = n(), F = P.busy, I = h(""), { client: L, data: R, pending: z, failed: B, status: V, reload: H } = e(async (e) => t(await e.GET("/redirect-domains")).data), U = o(() => R.value ?? []), W = o(() => [
			{
				accessorKey: "domain",
				header: N("cortex.redirect_domains.domain")
			},
			{
				id: "source",
				header: N("cortex.redirect_domains.source")
			},
			{
				id: "created",
				header: N("cortex.redirect_domains.created")
			},
			{
				id: "actions",
				header: N("cortex.actions"),
				meta: { class: {
					th: "text-right",
					td: "text-right"
				} }
			}
		]);
		async function G() {
			L && await P.run(async () => t(await L.POST("/redirect-domains", { body: { domain: I.value } }))) && (I.value = "", await H());
		}
		async function K(e) {
			L && await P.run(async () => t(await L.DELETE("/redirect-domains/{domain}", { params: { path: { domain: e.id } } }))) && await H();
		}
		return (e, t) => {
			let n = T, o = w, f = b, h = C, D = x, L = S, R = y, H = E;
			return m(), s(a, {
				title: _(N)("cortex.redirect_domains.title"),
				"screen-key": "cortex.redirect-domains",
				description: _(N)("cortex.redirect_domains.description")
			}, {
				default: v(() => [d(i, {
					ready: !_(z),
					failed: _(B),
					status: _(V)
				}, {
					default: v(() => [l("div", O, [
						d(r, {
							forbidden: _(P).forbidden.value,
							message: _(P).message.value
						}, null, 8, ["forbidden", "message"]),
						d(D, null, {
							header: v(() => [l("h3", k, g(_(N)("cortex.redirect_domains.add")), 1)]),
							default: v(() => [d(h, {
								class: "flex flex-wrap items-start gap-3",
								"data-testid": "cortex-add-domain-form",
								onSubmit: G
							}, {
								default: v(() => [d(o, {
									label: _(N)("cortex.redirect_domains.domain"),
									hint: _(N)("cortex.redirect_domains.domain_hint"),
									error: _(P).error("domain"),
									class: "w-80",
									required: ""
								}, {
									default: v(() => [d(n, {
										modelValue: _(I),
										"onUpdate:modelValue": t[0] ||= (e) => p(I) ? I.value = e : null,
										placeholder: "https://claude.ai",
										class: "w-full",
										"data-testid": "cortex-domain"
									}, null, 8, ["modelValue"])]),
									_: 1
								}, 8, [
									"label",
									"hint",
									"error"
								]), d(f, {
									type: "submit",
									icon: "i-lucide-plus",
									label: _(N)("cortex.redirect_domains.add"),
									loading: _(F),
									class: "mt-field-label",
									"data-testid": "cortex-add-domain"
								}, null, 8, ["label", "loading"])]),
								_: 1
							})]),
							_: 1
						}),
						_(U).length === 0 ? (m(), s(L, {
							key: 0,
							icon: "i-lucide-globe",
							title: _(N)("cortex.redirect_domains.empty"),
							variant: "naked",
							role: "status",
							"data-testid": "cortex-empty"
						}, null, 8, ["title"])) : (m(), s(H, {
							key: 1,
							data: _(U),
							columns: _(W),
							"data-testid": "cortex-redirect-domains"
						}, {
							"domain-cell": v(({ row: e }) => [l("code", {
								class: "text-xs",
								"data-testid": `cortex-domain-${e.original.id}`
							}, g(e.original.domain), 9, A)]),
							"source-cell": v(({ row: e }) => [e.original.owner_type ? (m(), c("span", j, [u(g(e.original.owner_id) + " ", 1), l("span", M, g(e.original.owner_type), 1)])) : (m(), s(R, {
								key: 1,
								color: "neutral",
								variant: "subtle",
								label: _(N)("cortex.redirect_domains.global")
							}, null, 8, ["label"]))]),
							"created-cell": v(({ row: e }) => [u(g(e.original.created_at ?? "—"), 1)]),
							"actions-cell": v(({ row: e }) => [d(f, {
								size: "xs",
								color: "neutral",
								variant: "ghost",
								icon: "i-lucide-trash",
								label: _(N)("cortex.redirect_domains.remove"),
								"data-testid": `cortex-remove-domain-${e.original.id}`,
								onClick: (t) => K(e.original)
							}, null, 8, [
								"label",
								"data-testid",
								"onClick"
							])]),
							_: 1
						}, 8, ["data", "columns"]))
					])]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				])]),
				_: 1
			}, 8, ["title", "description"]);
		};
	}
});
export { N as default };
