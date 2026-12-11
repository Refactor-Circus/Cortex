import { c as e, d as t, f as n, l as r, r as i, u as a } from "./cortex-DiuHYYcF.js";
import { t as o } from "./CortexActionError-DmjbkhnA.js";
import { t as s } from "./CortexToolPicker-BmXGkpkP.js";
import { AtriumSelect as c } from "@refactor-circus/atrium";
import { Fragment as l, computed as u, createBlock as d, createCommentVNode as f, createElementBlock as p, createElementVNode as m, createVNode as h, defineComponent as g, openBlock as _, reactive as v, renderList as y, shallowRef as b, toDisplayString as ee, unref as x, watch as S, withCtx as C } from "vue";
import { UButton as te, UCard as w, UCheckbox as T, UForm as E, UFormField as D, UInput as O, UTextarea as k } from "@refactor-circus/atrium/ui";
import { useI18n as A } from "vue-i18n";
// src/components/CortexAgentForm.vue?vue&type=script&setup=true&lang.ts
var j = { class: "grid gap-4 sm:grid-cols-2" }, M = { class: "flex flex-col gap-3" }, N = { class: "mb-2 text-sm font-medium" }, ne = { class: "grid gap-3 sm:grid-cols-2" }, re = { class: "flex flex-col gap-2" }, ie = { class: "flex flex-col gap-2" }, ae = { class: "flex items-center gap-2" }, P = /* @__PURE__ */ g({
	__name: "CortexAgentForm",
	props: { agent: {} },
	emits: ["saved"],
	setup(g, { emit: P }) {
		let F = g, I = P, L = [
			"temperature",
			"max_steps",
			"max_tokens",
			"top_p"
		], { t: R } = A(), z = t(), B = n(), V = b([]), H = b([]), U = b([]), W = b([]);
		function G() {
			let e = F.agent?.settings ?? {};
			return {
				name: F.agent?.name ?? "",
				slug: "",
				description: F.agent?.description ?? "",
				instructions: F.agent?.instructions ?? "",
				provider: F.agent?.provider ?? "",
				model: F.agent?.model ?? "",
				settings: Object.fromEntries(L.map((t) => [t, e[t] === void 0 || e[t] === null ? "" : String(e[t])])),
				tools: [...F.agent?.tools ?? []],
				sub_agents: [...F.agent?.sub_agents ?? []],
				concrete_sub_agents: [...F.agent?.concrete_sub_agents ?? []]
			};
		}
		let K = v(G());
		S(() => F.agent, () => Object.assign(K, G()));
		let q = u(() => {
			let e = V.value.map((e) => e.name);
			return K.provider && !e.includes(K.provider) ? [K.provider, ...e] : e;
		}), oe = u(() => [.../* @__PURE__ */ new Set([...V.value.flatMap((e) => e.models), ...F.agent?.model ? [F.agent.model] : []])]), J = u(() => H.value.map((e) => ({
			name: e.name,
			label: e.name,
			tags: e.tags
		}))), Y = u(() => U.value.filter((e, t, n) => e.slug !== F.agent?.slug && n.findIndex((t) => t.slug === e.slug) === t));
		function X(e) {
			return e.map((e) => ({
				label: e,
				value: e
			}));
		}
		function se(e) {
			K.provider = typeof e == "string" ? e : "", ce();
		}
		function Z(e, t, n) {
			let r = e.indexOf(t);
			n === !0 && r === -1 ? e.push(t) : n !== !0 && r !== -1 && e.splice(r, 1);
		}
		function ce() {
			let e = V.value.find((e) => e.name === K.provider)?.default_model;
			e && !K.model && (K.model = e);
		}
		async function le() {
			if (!z) return;
			let t = e(F.agent), [n, a, o, s, c] = await Promise.allSettled([
				z.GET("/providers").then((e) => i(e).data),
				z.GET("/tools").then((e) => i(e).data),
				z.GET("/virtual-agents", { params: { query: { per_page: 100 } } }).then((e) => i(e).data),
				z.GET("/concrete-agents").then((e) => i(e).data),
				t ? z.GET("/virtual-agents", { params: { query: {
					per_page: 100,
					...r(t)
				} } }).then((e) => i(e).data) : Promise.resolve([])
			]);
			V.value = n.status === "fulfilled" ? n.value : [], H.value = a.status === "fulfilled" ? a.value : [], U.value = [...c.status === "fulfilled" ? c.value : [], ...o.status === "fulfilled" ? o.value : []], W.value = s.status === "fulfilled" ? s.value : [];
		}
		function Q() {
			let e = Object.fromEntries(L.filter((e) => String(K.settings[e] ?? "").trim() !== "").map((e) => [e, Number(K.settings[e])]));
			return {
				name: K.name,
				...F.agent ? {} : { slug: K.slug },
				description: K.description === "" ? null : K.description,
				instructions: K.instructions,
				provider: K.provider === "" ? null : K.provider,
				model: K.model === "" ? null : K.model,
				settings: Object.keys(e).length ? e : null,
				tools: K.tools,
				sub_agents: K.sub_agents,
				concrete_sub_agents: K.concrete_sub_agents
			};
		}
		async function $() {
			if (!z) return;
			let t = null, n = F.agent;
			await B.run(async () => {
				let o = n ? await z.PATCH("/virtual-agents/{agent}", {
					params: { path: { agent: n.slug } },
					body: a({
						...Q(),
						...r(e(n))
					})
				}) : await z.POST("/virtual-agents", { body: a(Q()) });
				t = i(o).data;
			}) && t && I("saved", t);
		}
		return le(), (e, t) => {
			let n = O, r = D, i = k, a = c, u = T, v = te, b = E, S = w;
			return _(), d(S, null, {
				default: C(() => [h(b, {
					class: "flex flex-col gap-4",
					"data-testid": "cortex-agent-form",
					onSubmit: $
				}, {
					default: C(() => [
						h(o, {
							forbidden: x(B).forbidden.value,
							message: x(B).message.value
						}, null, 8, ["forbidden", "message"]),
						h(r, {
							label: x(R)("cortex.agent.name"),
							error: x(B).error("name"),
							required: ""
						}, {
							default: C(() => [h(n, {
								modelValue: x(K).name,
								"onUpdate:modelValue": t[0] ||= (e) => x(K).name = e,
								class: "w-full",
								"data-testid": "cortex-agent-name"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label", "error"]),
						g.agent ? f("", !0) : (_(), d(r, {
							key: 0,
							label: x(R)("cortex.agent.slug"),
							hint: x(R)("cortex.agent.slug_hint"),
							error: x(B).error("slug"),
							required: ""
						}, {
							default: C(() => [h(n, {
								modelValue: x(K).slug,
								"onUpdate:modelValue": t[1] ||= (e) => x(K).slug = e,
								class: "w-full",
								"data-testid": "cortex-agent-slug"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, [
							"label",
							"hint",
							"error"
						])),
						h(r, {
							label: x(R)("cortex.agent.description"),
							error: x(B).error("description")
						}, {
							default: C(() => [h(i, {
								modelValue: x(K).description,
								"onUpdate:modelValue": t[2] ||= (e) => x(K).description = e,
								class: "w-full",
								"data-testid": "cortex-agent-description"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label", "error"]),
						h(r, {
							label: x(R)("cortex.agent.prompt"),
							help: x(R)("cortex.agent.prompt_hint"),
							error: x(B).error("instructions"),
							required: ""
						}, {
							default: C(() => [h(i, {
								modelValue: x(K).instructions,
								"onUpdate:modelValue": t[3] ||= (e) => x(K).instructions = e,
								rows: 10,
								class: "w-full font-mono",
								"data-testid": "cortex-agent-instructions"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, [
							"label",
							"help",
							"error"
						]),
						m("div", j, [h(r, {
							label: x(R)("cortex.agent.provider"),
							error: x(B).error("provider")
						}, {
							default: C(() => [h(a, {
								"model-value": x(K).provider,
								items: X(x(q)),
								blank: x(R)("cortex.agent.provider_default"),
								class: "w-full",
								"data-testid": "cortex-agent-provider",
								"onUpdate:modelValue": se
							}, null, 8, [
								"model-value",
								"items",
								"blank"
							])]),
							_: 1
						}, 8, ["label", "error"]), h(r, {
							label: x(R)("cortex.agent.model"),
							error: x(B).error("model")
						}, {
							default: C(() => [h(a, {
								modelValue: x(K).model,
								"onUpdate:modelValue": t[4] ||= (e) => x(K).model = e,
								items: X(x(oe)),
								blank: x(R)("cortex.agent.provider_default"),
								class: "w-full",
								"data-testid": "cortex-agent-model"
							}, null, 8, [
								"modelValue",
								"items",
								"blank"
							])]),
							_: 1
						}, 8, ["label", "error"])]),
						m("fieldset", M, [m("legend", N, ee(x(R)("cortex.agent.settings")), 1), m("div", ne, [
							h(r, {
								label: x(R)("cortex.agent.temperature"),
								error: x(B).error("settings.temperature")
							}, {
								default: C(() => [h(n, {
									modelValue: x(K).settings.temperature,
									"onUpdate:modelValue": t[5] ||= (e) => x(K).settings.temperature = e,
									type: "number",
									step: "0.1",
									min: "0",
									max: "2",
									class: "w-full",
									"data-testid": "cortex-agent-temperature"
								}, null, 8, ["modelValue"])]),
								_: 1
							}, 8, ["label", "error"]),
							h(r, {
								label: x(R)("cortex.agent.max_steps"),
								error: x(B).error("settings.max_steps")
							}, {
								default: C(() => [h(n, {
									modelValue: x(K).settings.max_steps,
									"onUpdate:modelValue": t[6] ||= (e) => x(K).settings.max_steps = e,
									type: "number",
									min: "1",
									class: "w-full",
									"data-testid": "cortex-agent-max-steps"
								}, null, 8, ["modelValue"])]),
								_: 1
							}, 8, ["label", "error"]),
							h(r, {
								label: x(R)("cortex.agent.max_tokens"),
								error: x(B).error("settings.max_tokens")
							}, {
								default: C(() => [h(n, {
									modelValue: x(K).settings.max_tokens,
									"onUpdate:modelValue": t[7] ||= (e) => x(K).settings.max_tokens = e,
									type: "number",
									min: "1",
									class: "w-full",
									"data-testid": "cortex-agent-max-tokens"
								}, null, 8, ["modelValue"])]),
								_: 1
							}, 8, ["label", "error"]),
							h(r, {
								label: x(R)("cortex.agent.top_p"),
								error: x(B).error("settings.top_p")
							}, {
								default: C(() => [h(n, {
									modelValue: x(K).settings.top_p,
									"onUpdate:modelValue": t[8] ||= (e) => x(K).settings.top_p = e,
									type: "number",
									step: "0.05",
									min: "0",
									max: "1",
									class: "w-full",
									"data-testid": "cortex-agent-top-p"
								}, null, 8, ["modelValue"])]),
								_: 1
							}, 8, ["label", "error"])
						])]),
						x(J).length ? (_(), d(r, {
							key: 1,
							label: x(R)("cortex.agent.tools"),
							error: x(B).error("tools")
						}, {
							default: C(() => [h(s, {
								modelValue: x(K).tools,
								"onUpdate:modelValue": t[9] ||= (e) => x(K).tools = e,
								tools: x(J),
								"id-prefix": "cortex-agent-tool-"
							}, null, 8, ["modelValue", "tools"])]),
							_: 1
						}, 8, ["label", "error"])) : f("", !0),
						x(Y).length ? (_(), d(r, {
							key: 2,
							label: x(R)("cortex.agent.sub_agents"),
							error: x(B).error("sub_agents")
						}, {
							default: C(() => [m("div", re, [(_(!0), p(l, null, y(x(Y), (e) => (_(), d(u, {
								key: e.slug,
								"model-value": x(K).sub_agents.includes(e.slug),
								label: e.name,
								"data-testid": `cortex-sub-agent-${e.slug}`,
								"onUpdate:modelValue": (t) => Z(x(K).sub_agents, e.slug, t)
							}, null, 8, [
								"model-value",
								"label",
								"data-testid",
								"onUpdate:modelValue"
							]))), 128))])]),
							_: 1
						}, 8, ["label", "error"])) : f("", !0),
						x(W).length ? (_(), d(r, {
							key: 3,
							label: x(R)("cortex.agent.concrete_sub_agents"),
							error: x(B).error("concrete_sub_agents")
						}, {
							default: C(() => [m("div", ie, [(_(!0), p(l, null, y(x(W), (e) => (_(), d(u, {
								key: e.name,
								"model-value": x(K).concrete_sub_agents.includes(e.name),
								label: e.name,
								"data-testid": `cortex-concrete-sub-agent-${e.name}`,
								"onUpdate:modelValue": (t) => Z(x(K).concrete_sub_agents, e.name, t)
							}, null, 8, [
								"model-value",
								"label",
								"data-testid",
								"onUpdate:modelValue"
							]))), 128))])]),
							_: 1
						}, 8, ["label", "error"])) : f("", !0),
						m("div", ae, [h(v, {
							type: "submit",
							icon: "i-lucide-check",
							label: x(R)("cortex.agent.save"),
							loading: x(B).busy.value,
							"data-testid": "cortex-save-agent"
						}, null, 8, ["label", "loading"]), h(v, {
							to: "/cortex/virtual-agents",
							color: "neutral",
							variant: "ghost",
							label: x(R)("cortex.agent.cancel")
						}, null, 8, ["label"])])
					]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { P as t };
