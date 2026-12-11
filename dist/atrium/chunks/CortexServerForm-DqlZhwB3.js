import { c as e, d as t, f as n, l as r, r as i, t as a, u as o } from "./cortex-DiuHYYcF.js";
import { t as s } from "./CortexActionError-DmjbkhnA.js";
import { t as c } from "./CortexToolPicker-BmXGkpkP.js";
import { Fragment as l, computed as u, createBlock as d, createCommentVNode as f, createElementBlock as p, createElementVNode as m, createVNode as h, defineComponent as g, openBlock as _, reactive as v, renderList as y, shallowRef as b, toDisplayString as x, unref as S, watch as C, withCtx as w } from "vue";
import { UAlert as T, UButton as E, UCard as ee, UCheckbox as te, UForm as D, UFormField as O, UInput as k, UTextarea as A } from "@refactor-circus/atrium/ui";
import { useI18n as j } from "vue-i18n";
// src/components/CortexServerForm.vue?vue&type=script&setup=true&lang.ts
var M = ["data-testid"], N = { class: "mt-1" }, P = { "data-testid": "cortex-server-tools" }, F = {
	class: "flex flex-col gap-2",
	"data-testid": "cortex-server-agents"
}, ne = {
	class: "flex flex-col gap-2",
	"data-testid": "cortex-server-concrete-agents"
}, re = { class: "flex items-center gap-2" }, I = /* @__PURE__ */ g({
	__name: "CortexServerForm",
	props: { server: {} },
	emits: ["saved"],
	setup(g, { emit: I }) {
		let L = g, R = I, { t: z } = j(), B = t(), V = n(), H = b([]), U = b([]), W = b([]);
		function G() {
			return {
				name: L.server?.name ?? "",
				slug: "",
				description: L.server?.description ?? "",
				tools: [...L.server?.tools ?? []],
				virtual_agents: [...L.server?.virtual_agents ?? []],
				concrete_agents: [...L.server?.concrete_agents ?? []]
			};
		}
		let K = v(G());
		C(() => L.server, () => Object.assign(K, G()));
		let q = u(() => L.server?.missing ?? {
			tools: [],
			virtual_agents: [],
			concrete_agents: []
		}), J = u(() => a.filter((e) => q.value[e].length > 0)), Y = u(() => ({
			tools: z("cortex.virtual_servers.tools"),
			virtual_agents: z("cortex.virtual_servers.virtual_agents"),
			concrete_agents: z("cortex.virtual_servers.concrete_agents")
		}));
		function X(e, t) {
			return q.value[e].includes(t) ? z("cortex.virtual_servers.missing_marker", { entry: t }) : t;
		}
		let ie = u(() => {
			let e = H.value.map((e) => ({
				name: e.name,
				label: X("tools", e.name),
				tags: e.tags
			})), t = new Set(e.map((e) => e.name)), n = (L.server?.tools ?? []).filter((e) => !t.has(e)).map((e) => ({
				name: e,
				label: X("tools", e),
				tags: []
			}));
			return [...e, ...n];
		}), Z = u(() => {
			let e = /* @__PURE__ */ new Map();
			for (let t of U.value) e.has(t.slug) || e.set(t.slug, t.name);
			for (let t of L.server?.virtual_agents ?? []) e.has(t) || e.set(t, t);
			return [...e].map(([e, t]) => ({
				slug: e,
				name: t
			}));
		}), ae = u(() => [.../* @__PURE__ */ new Set([...W.value.map((e) => e.name), ...L.server?.concrete_agents ?? []])].map((e) => ({
			name: e,
			label: X("concrete_agents", e)
		})));
		function Q(e, t, n) {
			let r = e.indexOf(t);
			n === !0 && r === -1 ? e.push(t) : n !== !0 && r !== -1 && e.splice(r, 1);
		}
		async function oe() {
			if (!B) return;
			let t = e(L.server), [n, a, o, s] = await Promise.allSettled([
				B.GET("/tools").then((e) => i(e).data),
				B.GET("/virtual-agents", { params: { query: { per_page: 100 } } }).then((e) => i(e).data),
				B.GET("/concrete-agents").then((e) => i(e).data),
				t ? B.GET("/virtual-agents", { params: { query: {
					per_page: 100,
					...r(t)
				} } }).then((e) => i(e).data) : Promise.resolve([])
			]);
			H.value = n.status === "fulfilled" ? n.value : [], U.value = [...s.status === "fulfilled" ? s.value : [], ...a.status === "fulfilled" ? a.value : []], W.value = o.status === "fulfilled" ? o.value : [];
		}
		function $() {
			return {
				name: K.name,
				...L.server ? {} : { slug: K.slug },
				description: K.description === "" ? null : K.description,
				tools: K.tools,
				virtual_agents: K.virtual_agents,
				concrete_agents: K.concrete_agents
			};
		}
		async function se() {
			if (!B) return;
			let t = null, n = L.server;
			await V.run(async () => {
				let a = n ? await B.PATCH("/virtual-servers/{server}", {
					params: { path: { server: n.slug } },
					body: o({
						...$(),
						...r(e(n))
					})
				}) : await B.POST("/virtual-servers", { body: o($()) });
				t = i(a).data;
			}) && t && R("saved", t);
		}
		return oe(), (e, t) => {
			let n = T, r = k, i = O, a = A, o = te, u = E, v = D, b = ee;
			return _(), d(b, null, {
				default: w(() => [h(v, {
					class: "flex flex-col gap-4",
					"data-testid": "cortex-server-form",
					onSubmit: se
				}, {
					default: w(() => [
						h(s, {
							forbidden: S(V).forbidden.value,
							message: S(V).message.value
						}, null, 8, ["forbidden", "message"]),
						S(J).length ? (_(), d(n, {
							key: 0,
							color: "warning",
							variant: "subtle",
							icon: "i-lucide-triangle-alert",
							title: S(z)("cortex.virtual_servers.missing_title"),
							"data-testid": "cortex-server-missing"
						}, {
							description: w(() => [(_(!0), p(l, null, y(S(J), (e) => (_(), p("p", {
								key: e,
								"data-testid": `cortex-missing-${e}`
							}, x(S(z)("cortex.virtual_servers.missing_list", {
								list: S(Y)[e],
								entries: S(q)[e].join(", ")
							})), 9, M))), 128)), m("p", N, x(S(z)("cortex.virtual_servers.missing_hint")), 1)]),
							_: 1
						}, 8, ["title"])) : f("", !0),
						h(i, {
							label: S(z)("cortex.virtual_servers.name"),
							error: S(V).error("name"),
							required: ""
						}, {
							default: w(() => [h(r, {
								modelValue: S(K).name,
								"onUpdate:modelValue": t[0] ||= (e) => S(K).name = e,
								class: "w-full",
								"data-testid": "cortex-server-name"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label", "error"]),
						g.server ? f("", !0) : (_(), d(i, {
							key: 1,
							label: S(z)("cortex.virtual_servers.slug"),
							hint: S(z)("cortex.virtual_servers.slug_hint"),
							error: S(V).error("slug"),
							required: ""
						}, {
							default: w(() => [h(r, {
								modelValue: S(K).slug,
								"onUpdate:modelValue": t[1] ||= (e) => S(K).slug = e,
								class: "w-full",
								"data-testid": "cortex-server-slug"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, [
							"label",
							"hint",
							"error"
						])),
						h(i, {
							label: S(z)("cortex.virtual_servers.description_field"),
							error: S(V).error("description")
						}, {
							default: w(() => [h(a, {
								modelValue: S(K).description,
								"onUpdate:modelValue": t[2] ||= (e) => S(K).description = e,
								class: "w-full",
								"data-testid": "cortex-server-description"
							}, null, 8, ["modelValue"])]),
							_: 1
						}, 8, ["label", "error"]),
						h(i, {
							label: S(z)("cortex.virtual_servers.tools"),
							error: S(V).error("tools")
						}, {
							default: w(() => [m("div", P, [h(c, {
								modelValue: S(K).tools,
								"onUpdate:modelValue": t[3] ||= (e) => S(K).tools = e,
								tools: S(ie),
								"id-prefix": "cortex-server-tool-"
							}, null, 8, ["modelValue", "tools"])])]),
							_: 1
						}, 8, ["label", "error"]),
						h(i, {
							label: S(z)("cortex.virtual_servers.virtual_agents"),
							error: S(V).error("virtual_agents")
						}, {
							default: w(() => [m("div", F, [(_(!0), p(l, null, y(S(Z), (e) => (_(), d(o, {
								key: e.slug,
								"model-value": S(K).virtual_agents.includes(e.slug),
								label: e.name,
								"data-testid": `cortex-server-agent-${e.slug}`,
								"onUpdate:modelValue": (t) => Q(S(K).virtual_agents, e.slug, t)
							}, null, 8, [
								"model-value",
								"label",
								"data-testid",
								"onUpdate:modelValue"
							]))), 128))])]),
							_: 1
						}, 8, ["label", "error"]),
						h(i, {
							label: S(z)("cortex.virtual_servers.concrete_agents"),
							error: S(V).error("concrete_agents")
						}, {
							default: w(() => [m("div", ne, [(_(!0), p(l, null, y(S(ae), (e) => (_(), d(o, {
								key: e.name,
								"model-value": S(K).concrete_agents.includes(e.name),
								label: e.label,
								"data-testid": `cortex-server-concrete-${e.name}`,
								"onUpdate:modelValue": (t) => Q(S(K).concrete_agents, e.name, t)
							}, null, 8, [
								"model-value",
								"label",
								"data-testid",
								"onUpdate:modelValue"
							]))), 128))])]),
							_: 1
						}, 8, ["label", "error"]),
						m("div", re, [h(u, {
							type: "submit",
							icon: "i-lucide-check",
							label: S(z)("cortex.virtual_servers.save"),
							loading: S(V).busy.value,
							"data-testid": "cortex-save-server"
						}, null, 8, ["label", "loading"]), h(u, {
							to: "/cortex/virtual-servers",
							color: "neutral",
							variant: "ghost",
							label: S(z)("cortex.virtual_servers.cancel")
						}, null, 8, ["label"])])
					]),
					_: 1
				})]),
				_: 1
			});
		};
	}
});
export { I as t };
