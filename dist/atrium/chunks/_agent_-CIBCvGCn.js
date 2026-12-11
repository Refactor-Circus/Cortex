import { f as e, p as t, r as n, u as r } from "./cortex-DiuHYYcF.js";
import { t as i } from "./CortexActionError-DmjbkhnA.js";
import { t as a } from "./CortexLoad-IWQzuE-R.js";
import { t as o } from "./CortexPage-CaKTMx-8.js";
import { t as s } from "./CortexToolPicker-BmXGkpkP.js";
import { t as c } from "./CortexVersions-BQhTYzT7.js";
import { Fragment as l, computed as u, createBlock as d, createCommentVNode as f, createElementBlock as p, createElementVNode as m, createVNode as h, defineComponent as g, isRef as _, openBlock as v, ref as y, renderList as b, toDisplayString as x, unref as S, watch as C, withCtx as w } from "vue";
import { UAlert as T, UBadge as E, UButton as D, UCard as O } from "@refactor-circus/atrium/ui";
import { useI18n as k } from "vue-i18n";
import { useRoute as A } from "vue-router";
// src/pages/concrete-agents/[agent].vue?vue&type=script&setup=true&lang.ts
var j = {
	key: 0,
	class: "flex flex-col gap-3"
}, M = { class: "font-medium" }, N = {
	class: "mb-2 text-sm text-muted",
	"data-testid": "cortex-not-overridable"
}, P = { class: "overflow-x-auto whitespace-pre-wrap rounded-md bg-elevated p-3 text-xs" }, F = { class: "flex flex-wrap items-center gap-2" }, I = { class: "font-medium" }, L = { class: "flex flex-col gap-4" }, R = { class: "flex items-center gap-2" }, z = {
	key: 2,
	class: "flex flex-col gap-1 text-sm",
	"data-testid": "cortex-agent-tools-served"
}, B = { class: "text-xs" }, V = /* @__PURE__ */ g({
	__name: "[agent]",
	setup(g) {
		let { t: V } = k(), H = A(), U = e(), W = u(() => String(H.params.agent)), G = () => ({ params: { path: { agent: W.value } } }), { client: K, data: q, pending: J, failed: Y, status: X, reload: Z } = t(async (e) => {
			let [t, r] = await Promise.all([e.GET("/concrete-agents/{agent}", G()).then((e) => n(e).data), e.GET("/tools").then((e) => n(e).data).catch(() => [])]);
			return {
				agent: t,
				registered: r
			};
		}), Q = u(() => q.value?.agent ?? null), $ = y([]);
		C(Q, (e) => {
			$.value = [...e?.tools ?? []];
		}, { immediate: !0 });
		let ee = u(() => {
			let e = Q.value?.default_tools ?? [], t = q.value?.registered ?? [];
			return [...e.map((e) => ({
				name: e,
				label: e,
				tags: t.find((t) => t.name === e)?.tags ?? []
			})), ...t.filter((t) => !e.includes(t.name)).map((e) => ({
				name: e.name,
				label: e.name,
				tags: e.tags
			}))];
		}), te = {
			list: async () => n(await K.GET("/concrete-agents/{agent}/versions", G())).data,
			store: async (e) => n(await K.POST("/concrete-agents/{agent}/versions", {
				...G(),
				body: e
			})),
			publish: async (e) => n(await K.POST("/concrete-agents/{agent}/versions/{version}/publish", { params: { path: {
				agent: W.value,
				version: e
			} } })),
			destroy: async () => n(await K.DELETE("/concrete-agents/{agent}/override", G()))
		};
		async function ne() {
			K && await U.run(async () => n(await K.PUT("/concrete-agents/{agent}/tools", {
				...G(),
				body: r({ tools: $.value })
			}))) && await Z();
		}
		async function re() {
			K && window.confirm(V("cortex.tools.confirm_restore")) && await U.run(async () => n(await K.PUT("/concrete-agents/{agent}/tools", {
				...G(),
				body: r({ tools: null })
			}))) && await Z();
		}
		return (e, t) => {
			let n = D, r = O, u = E, g = T;
			return v(), d(o, {
				title: S(W),
				"screen-key": "cortex.concrete-agent",
				record: S(W),
				back: {
					to: "/cortex/concrete-agents",
					label: S(V)("cortex.concrete_agents.title")
				}
			}, {
				actions: w(() => [h(n, {
					variant: "outline",
					icon: "i-lucide-play",
					to: `/cortex/run?agent=concrete:${S(W)}`,
					label: S(V)("cortex.run.run"),
					"data-testid": "cortex-run-agent"
				}, null, 8, ["to", "label"])]),
				default: w(() => [h(a, {
					ready: !S(J) && S(Q) !== null,
					failed: S(Y),
					status: S(X)
				}, {
					default: w(() => [S(Q) ? (v(), p("div", j, [S(Q).overridable ? (v(), d(c, {
						key: 0,
						api: te,
						live: S(Q).instructions,
						"live-title": S(V)("cortex.agent.prompt"),
						published: S(Q).published_version,
						override: "",
						onChanged: S(Z)
					}, null, 8, [
						"live",
						"live-title",
						"published",
						"onChanged"
					])) : (v(), d(r, { key: 1 }, {
						header: w(() => [m("h3", M, x(S(V)("cortex.agent.prompt")), 1)]),
						default: w(() => [m("p", N, x(S(V)("cortex.concrete_agents.not_overridable")), 1), m("pre", P, x(S(Q).instructions), 1)]),
						_: 1
					})), h(r, { "data-testid": "cortex-agent-tools" }, {
						header: w(() => [m("div", F, [m("h3", I, x(S(V)("cortex.agent.tools")), 1), S(Q).tools_overridden ? (v(), d(u, {
							key: 0,
							color: "success",
							variant: "subtle",
							label: S(V)("cortex.tools.overridden"),
							"data-status": "overridden"
						}, null, 8, ["label"])) : (v(), d(u, {
							key: 1,
							color: "neutral",
							variant: "subtle",
							label: S(V)("cortex.versions.from_code"),
							"data-status": "from_code"
						}, null, 8, ["label"]))])]),
						default: w(() => [m("div", L, [
							h(i, {
								forbidden: S(U).forbidden.value,
								message: S(U).message.value
							}, null, 8, ["forbidden", "message"]),
							S(U).error("tools") ? (v(), d(g, {
								key: 0,
								color: "error",
								variant: "subtle",
								title: S(U).error("tools"),
								"data-testid": "cortex-tools-error"
							}, null, 8, ["title"])) : f("", !0),
							S(Q).tools_overridable ? (v(), p(l, { key: 1 }, [h(s, {
								modelValue: S($),
								"onUpdate:modelValue": t[0] ||= (e) => _($) ? $.value = e : null,
								tools: S(ee),
								"id-prefix": "cortex-agent-tool-"
							}, null, 8, ["modelValue", "tools"]), m("div", R, [h(n, {
								icon: "i-lucide-check",
								label: S(V)("cortex.tools.save"),
								loading: S(U).busy.value,
								"data-testid": "cortex-save-tools",
								onClick: ne
							}, null, 8, ["label", "loading"]), S(Q).tools_overridden ? (v(), d(n, {
								key: 0,
								color: "neutral",
								variant: "ghost",
								icon: "i-lucide-undo-2",
								label: S(V)("cortex.tools.restore"),
								"data-testid": "cortex-restore-tools",
								onClick: re
							}, null, 8, ["label"])) : f("", !0)])], 64)) : (v(), p("ul", z, [(v(!0), p(l, null, b(S(Q).tools, (e) => (v(), p("li", { key: e }, [m("code", B, x(e), 1)]))), 128))]))
						])]),
						_: 1
					})])) : f("", !0)]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				])]),
				_: 1
			}, 8, [
				"title",
				"record",
				"back"
			]);
		};
	}
});
export { V as default };
