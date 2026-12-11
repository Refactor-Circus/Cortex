import { a as e, d as t, i as n, n as r, o as i, r as a, s as o, u as s } from "./cortex-BFMfjNV4.js";
import { t as c } from "./CortexActionError-DmjbkhnA.js";
import { t as l } from "./CortexLoad-IWQzuE-R.js";
import { t as u } from "./CortexPage-CaKTMx-8.js";
import { AtriumDetails as d } from "@refactor-circus/atrium";
import { computed as f, createBlock as p, createCommentVNode as m, createElementBlock as h, createElementVNode as g, createVNode as _, defineComponent as v, isRef as y, openBlock as b, ref as x, shallowRef as S, toDisplayString as C, unref as w, withCtx as T } from "vue";
import { UAlert as E, UButton as ee, UCard as te, UEmpty as ne, UForm as re, UFormField as D, USelect as O, UTextarea as k } from "@refactor-circus/atrium/ui";
import { useI18n as A } from "vue-i18n";
import { useRoute as j } from "vue-router";
// src/pages/run.vue?vue&type=script&setup=true&lang.ts
var M = { class: "flex max-w-2xl flex-col gap-5" }, N = { class: "font-medium" }, P = {
	class: "overflow-x-auto whitespace-pre-wrap rounded-md bg-elevated p-3 text-xs",
	"data-testid": "cortex-run-text"
}, F = {
	key: 0,
	class: "mt-4"
}, I = { class: "mb-2 text-sm font-semibold" }, L = /* @__PURE__ */ v({
	__name: "run",
	setup(v) {
		let { t: L } = A(), R = j(), z = s(), B = n(R.query), { client: V, data: H, pending: U, failed: W, status: G } = t(async (e) => {
			if (B.invalid) return null;
			let t = await a(e, B.owner);
			return r(await e.GET("/runnable-agents", { params: { query: t } })).data;
		}), K = f(() => H.value ?? []);
		function q(t, n, r) {
			return `${t}:${n}${r ? `@${e(r)}` : ""}`;
		}
		function J(t) {
			let n = i(t);
			return n ? `${t.name} (${e(n)})` : t.name;
		}
		let Y = f(() => K.value.map((e) => ({
			label: J(e),
			value: q(e.type === "concrete_agent" ? "concrete" : "virtual", e.key, i(e))
		})));
		function ie() {
			let t = typeof R.query.agent == "string" ? R.query.agent : "";
			return t.startsWith("virtual:") && B.owner ? `${t}@${e(B.owner)}` : t;
		}
		function ae(e) {
			let [t, n] = e.split(/:(.*)/s), [r, i] = (n ?? "").split(/@(.*)/s), [a, o] = (i ?? "").split(/:(.*)/s);
			return {
				type: t,
				key: r === "" ? void 0 : r,
				owner: i && a && o ? {
					owner_type: a,
					owner_id: o
				} : null
			};
		}
		let X = x(ie()), Z = x(""), Q = S(null), $ = f(() => {
			let e = Q.value?.usage;
			return e && typeof e == "object" ? Object.entries(e).map(([e, t]) => ({
				key: e,
				label: e,
				value: typeof t == "object" ? JSON.stringify(t) : String(t),
				mono: !0
			})) : [];
		});
		async function oe() {
			let { type: e, key: t, owner: n } = ae(X.value);
			V && t && (Q.value = null, await z.run(async () => {
				let i = e === "concrete" ? await V.POST("/concrete-agents/{agent}/run", {
					params: { path: { agent: t } },
					body: { input: Z.value }
				}) : await V.POST("/virtual-agents/{agent}/run", {
					params: { path: { agent: t } },
					body: {
						input: Z.value,
						...o(n)
					}
				});
				Q.value = r(i).data;
			}));
		}
		return (e, t) => {
			let n = E, r = ne, i = O, a = D, o = k, s = ee, f = re, v = te, x = d;
			return b(), p(u, {
				title: w(L)("cortex.run.title"),
				"screen-key": "cortex.run"
			}, {
				default: T(() => [w(B).invalid ? (b(), p(n, {
					key: 0,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: w(L)("cortex.state.invalid_owner"),
					"data-testid": "cortex-invalid-owner"
				}, null, 8, ["title"])) : (b(), p(l, {
					key: 1,
					ready: !w(U),
					failed: w(W),
					status: w(G)
				}, {
					default: T(() => [g("div", M, [w(K).length === 0 ? (b(), p(r, {
						key: 0,
						icon: "i-lucide-bot",
						title: w(L)("cortex.run.none"),
						variant: "naked",
						role: "status",
						"data-testid": "cortex-no-runnable-agents"
					}, null, 8, ["title"])) : (b(), p(v, { key: 1 }, {
						default: T(() => [_(f, {
							class: "flex flex-col gap-4",
							"data-testid": "cortex-run-form",
							onSubmit: oe
						}, {
							default: T(() => [
								_(c, {
									forbidden: w(z).forbidden.value,
									message: w(z).message.value
								}, null, 8, ["forbidden", "message"]),
								_(a, {
									label: w(L)("cortex.run.agent"),
									error: w(z).error("agent"),
									required: ""
								}, {
									default: T(() => [_(i, {
										modelValue: w(X),
										"onUpdate:modelValue": t[0] ||= (e) => y(X) ? X.value = e : null,
										items: w(Y),
										placeholder: w(L)("cortex.run.select_agent"),
										class: "w-full",
										"data-testid": "cortex-run-agent-select"
									}, null, 8, [
										"modelValue",
										"items",
										"placeholder"
									])]),
									_: 1
								}, 8, ["label", "error"]),
								_(a, {
									label: w(L)("cortex.run.input"),
									error: w(z).error("input"),
									required: ""
								}, {
									default: T(() => [_(o, {
										modelValue: w(Z),
										"onUpdate:modelValue": t[1] ||= (e) => y(Z) ? Z.value = e : null,
										rows: 6,
										class: "w-full",
										"data-testid": "cortex-run-input"
									}, null, 8, ["modelValue"])]),
									_: 1
								}, 8, ["label", "error"]),
								g("div", null, [_(s, {
									type: "submit",
									icon: "i-lucide-play",
									label: w(L)("cortex.run.run"),
									loading: w(z).busy.value,
									disabled: w(X) === "",
									"data-testid": "cortex-run"
								}, null, 8, [
									"label",
									"loading",
									"disabled"
								])])
							]),
							_: 1
						})]),
						_: 1
					})), w(Q) ? (b(), p(v, {
						key: 2,
						"data-testid": "cortex-run-result"
					}, {
						header: T(() => [g("h3", N, C(w(L)("cortex.run.response")), 1)]),
						default: T(() => [g("pre", P, C(w(Q).text), 1), w($).length ? (b(), h("div", F, [g("h4", I, C(w(L)("cortex.run.usage")), 1), _(x, {
							items: w($),
							"data-testid": "cortex-run-usage"
						}, null, 8, ["items"])])) : m("", !0)]),
						_: 1
					})) : m("", !0)])]),
					_: 1
				}, 8, [
					"ready",
					"failed",
					"status"
				]))]),
				_: 1
			}, 8, ["title"]);
		};
	}
});
export { L as default };
