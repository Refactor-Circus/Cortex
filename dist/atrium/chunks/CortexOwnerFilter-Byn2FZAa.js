import { Fragment as e, computed as t, createBlock as n, createCommentVNode as r, createElementBlock as i, createVNode as a, defineComponent as o, isRef as s, openBlock as c, ref as l, unref as u, watch as d, withCtx as f } from "vue";
import { UButton as p, UForm as m, UFormField as h, UInput as g, USelect as _ } from "@refactor-circus/atrium/ui";
import { useI18n as v } from "vue-i18n";
// src/components/CortexOwnerFilter.vue
var y = /* @__PURE__ */ o({
	__name: "CortexOwnerFilter",
	props: {
		modelValue: {},
		canListAll: { type: Boolean }
	},
	emits: ["update:modelValue"],
	setup(o, { emit: y }) {
		let b = o, x = y, { t: S } = v(), C = l(b.modelValue.mode), w = l(b.modelValue.mode === "owner" ? b.modelValue.owner.owner_type : ""), T = l(b.modelValue.mode === "owner" ? b.modelValue.owner.owner_id : "");
		d(() => b.modelValue, (e) => {
			C.value = e.mode, e.mode === "owner" && (w.value = e.owner.owner_type, T.value = e.owner.owner_id);
		});
		let E = t(() => [
			{
				label: S("cortex.owner.unowned"),
				value: "unowned"
			},
			...b.canListAll || C.value === "all" ? [{
				label: S("cortex.owner.any"),
				value: "all"
			}] : [],
			{
				label: S("cortex.owner.specific"),
				value: "owner"
			}
		]), D = t(() => w.value.trim() !== "" && T.value.trim() !== "" && !w.value.includes(":"));
		function O(e) {
			C.value = e === "all" || e === "owner" ? e : "unowned", (C.value === "unowned" || C.value === "all") && x("update:modelValue", { mode: C.value });
		}
		function k() {
			D.value && x("update:modelValue", {
				mode: "owner",
				owner: {
					owner_type: w.value.trim(),
					owner_id: T.value.trim()
				}
			});
		}
		return (t, o) => {
			let l = _, d = h, v = g, y = p, b = m;
			return c(), n(b, {
				class: "flex flex-wrap items-end gap-2",
				"data-testid": "cortex-owner-filter",
				onSubmit: k
			}, {
				default: f(() => [a(d, { label: u(S)("cortex.owner.filter") }, {
					default: f(() => [a(l, {
						"model-value": u(C),
						items: u(E),
						class: "w-48",
						"data-testid": "cortex-owner-mode",
						"onUpdate:modelValue": O
					}, null, 8, ["model-value", "items"])]),
					_: 1
				}, 8, ["label"]), u(C) === "owner" ? (c(), i(e, { key: 0 }, [
					a(d, {
						label: u(S)("cortex.owner.type"),
						required: ""
					}, {
						default: f(() => [a(v, {
							modelValue: u(w),
							"onUpdate:modelValue": o[0] ||= (e) => s(w) ? w.value = e : null,
							"data-testid": "cortex-owner-type"
						}, null, 8, ["modelValue"])]),
						_: 1
					}, 8, ["label"]),
					a(d, {
						label: u(S)("cortex.owner.id"),
						required: ""
					}, {
						default: f(() => [a(v, {
							modelValue: u(T),
							"onUpdate:modelValue": o[1] ||= (e) => s(T) ? T.value = e : null,
							"data-testid": "cortex-owner-id"
						}, null, 8, ["modelValue"])]),
						_: 1
					}, 8, ["label"]),
					a(y, {
						type: "submit",
						icon: "i-lucide-filter",
						label: u(S)("cortex.owner.apply"),
						disabled: !u(D),
						"data-testid": "cortex-owner-apply"
					}, null, 8, ["label", "disabled"])
				], 64)) : r("", !0)]),
				_: 1
			});
		};
	}
});
export { y as t };
