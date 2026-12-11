import { Fragment as e, computed as t, createBlock as n, createCommentVNode as r, createElementBlock as i, createElementVNode as a, createVNode as o, defineComponent as s, isRef as c, mergeModels as l, openBlock as u, ref as d, renderList as f, toDisplayString as p, unref as m, useModel as h } from "vue";
import { UBadge as g, UButton as _, UCheckbox as v, UInput as y, USwitch as b } from "@refactor-circus/atrium/ui";
import { useI18n as x } from "vue-i18n";
// src/components/CortexToolPicker.vue?vue&type=script&setup=true&lang.ts
var S = {
	class: "flex flex-col gap-3",
	"data-testid": "cortex-tool-picker"
}, C = { class: "flex flex-wrap items-center gap-3" }, w = {
	class: "ml-auto text-xs text-muted",
	"data-testid": "cortex-selected-count"
}, T = {
	key: 0,
	class: "flex flex-wrap gap-2",
	"data-testid": "cortex-picker-tags"
}, E = { class: "flex max-h-80 flex-col gap-2 overflow-y-auto" }, D = /* @__PURE__ */ s({
	__name: "CortexToolPicker",
	props: /*@__PURE__*/ l({
		tools: {},
		idPrefix: {}
	}, {
		modelValue: { required: !0 },
		modelModifiers: {}
	}),
	emits: ["update:modelValue"],
	setup(s) {
		let l = s, D = h(s, "modelValue"), { t: O } = x(), k = d(null), A = d(""), j = d(!1), M = t(() => [...new Set(l.tools.flatMap((e) => e.tags))].sort());
		function N(e) {
			return (k.value === null || e.tags.includes(k.value)) && (A.value === "" || e.name.toLowerCase().includes(A.value.toLowerCase())) && (!j.value || D.value.includes(e.name));
		}
		let P = t(() => l.tools.filter(N));
		function F(e, t) {
			D.value = t === !0 ? [...D.value.filter((t) => t !== e), e] : D.value.filter((t) => t !== e);
		}
		return (t, l) => {
			let d = y, h = b, x = _, N = v, I = g;
			return u(), i("div", S, [
				a("div", C, [
					o(d, {
						modelValue: m(A),
						"onUpdate:modelValue": l[0] ||= (e) => c(A) ? A.value = e : null,
						icon: "i-lucide-search",
						placeholder: m(O)("cortex.tools.search"),
						"data-testid": "cortex-tool-search"
					}, null, 8, ["modelValue", "placeholder"]),
					o(h, {
						modelValue: m(j),
						"onUpdate:modelValue": l[1] ||= (e) => c(j) ? j.value = e : null,
						label: m(O)("cortex.tools.selected_only"),
						"data-testid": "cortex-selected-only"
					}, null, 8, ["modelValue", "label"]),
					a("span", w, p(m(O)("cortex.tools.selected", { count: D.value.length })), 1)
				]),
				m(M).length ? (u(), i("div", T, [o(x, {
					size: "xs",
					variant: m(k) === null ? "solid" : "outline",
					color: "neutral",
					label: m(O)("cortex.tools.all_tags"),
					onClick: l[2] ||= () => {
						k.value = null;
					}
				}, null, 8, ["variant", "label"]), (u(!0), i(e, null, f(m(M), (e) => (u(), n(x, {
					key: e,
					size: "xs",
					variant: m(k) === e ? "solid" : "outline",
					color: "neutral",
					label: e,
					"data-testid": `cortex-picker-tag-${e}`,
					onClick: () => {
						k.value = m(k) === e ? null : e;
					}
				}, null, 8, [
					"variant",
					"label",
					"data-testid",
					"onClick"
				]))), 128))])) : r("", !0),
				a("div", E, [(u(!0), i(e, null, f(m(P), (t) => (u(), i("div", {
					key: t.name,
					class: "flex flex-wrap items-center gap-2"
				}, [o(N, {
					"model-value": D.value.includes(t.name),
					label: t.label,
					"data-testid": `${s.idPrefix ?? "cortex-tool-"}${t.name}`,
					"onUpdate:modelValue": (e) => F(t.name, e)
				}, null, 8, [
					"model-value",
					"label",
					"data-testid",
					"onUpdate:modelValue"
				]), (u(!0), i(e, null, f(t.tags, (e) => (u(), n(I, {
					key: e,
					color: "neutral",
					variant: "subtle",
					size: "sm",
					label: e
				}, null, 8, ["label"]))), 128))]))), 128))])
			]);
		};
	}
});
export { D as t };
