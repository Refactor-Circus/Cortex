import { AtriumIntegrationError as e, atriumStatus as t, useAtriumIntegration as n } from "@refactor-circus/atrium";
import { ref as r, shallowRef as i } from "vue";
// src/components/cortex.ts
var a = [
	"tools",
	"virtual_agents",
	"concrete_agents"
];
function o(e) {
	return a.reduce((t, n) => t + (e.missing[n]?.length ?? 0), 0);
}
function s(e, t, n = "") {
	return `/cortex/virtual-servers/${encodeURIComponent(e)}${n}${f(t)}`;
}
function c(e) {
	let t = e.owner_type, n = e.owner_id, r = (e) => e == null || e === "";
	return r(t) && r(n) ? {
		owner: null,
		invalid: !1
	} : typeof t != "string" || typeof n != "string" || t === "" || n === "" || t.includes(":") ? {
		owner: null,
		invalid: !0
	} : {
		owner: {
			owner_type: t,
			owner_id: n
		},
		invalid: !1
	};
}
function l(e) {
	return e ? {
		owner_type: e.owner_type,
		owner_id: e.owner_id
	} : {};
}
function u(e) {
	return e?.owner_type && e.owner_id ? {
		owner_type: e.owner_type,
		owner_id: e.owner_id
	} : null;
}
function d(e) {
	return e ? `${e.owner_type}:${e.owner_id}` : "";
}
function f(e) {
	return e ? `?${new URLSearchParams(l(e)).toString()}` : "";
}
function p(e, t) {
	return `/cortex/virtual-agents/${encodeURIComponent(e)}${f(t)}`;
}
function m(e, t) {
	return `/cortex/run?${new URLSearchParams({
		agent: `virtual:${e}`,
		...l(t)
	}).toString()}`;
}
async function h(e) {
	try {
		return v(await e.GET("/settings-summary")).data.can_list_all_owners === !0;
	} catch {
		return !1;
	}
}
async function g(e, t) {
	return t ? l(t) : await h(e) ? { all_owners: "true" } : {};
}
function _() {
	return n("cortex").client;
}
function v(t) {
	if (!t.response.ok) throw new e(t.response.status, t.error);
	return t.data;
}
function y(e) {
	return e;
}
function b(e) {
	let n = _(), a = i(null), o = r(!0), s = r(!1), c = r(null);
	async function l() {
		if (!n) o.value = !1;
		else {
			o.value = a.value === null;
			try {
				a.value = await e(n), s.value = !1, c.value = null;
			} catch (e) {
				s.value = !0, c.value = t(e);
			} finally {
				o.value = !1;
			}
		}
	}
	return l(), {
		client: n,
		data: a,
		pending: o,
		failed: s,
		status: c,
		reload: l
	};
}
function x() {
	let n = r({}), i = r(null), a = r(!1), o = r(!1);
	async function s(r) {
		o.value = !0, n.value = {}, i.value = null, a.value = !1;
		try {
			return await r(), !0;
		} catch (r) {
			let o = t(r), s = r instanceof e ? r.body : null;
			return o === 403 ? a.value = !0 : o === 422 && s?.errors ? n.value = s.errors : i.value = typeof s?.message == "string" ? s.message : r instanceof Error ? r.message : String(r), !1;
		} finally {
			o.value = !1;
		}
	}
	function c(e) {
		let t = n.value[e]?.[0];
		if (t) return t;
		let r = Object.keys(n.value).find((t) => t.startsWith(`${e}.`));
		return r ? n.value[r]?.[0] : void 0;
	}
	return {
		errors: n,
		message: i,
		forbidden: a,
		busy: o,
		run: s,
		error: c
	};
}
export { o as a, u as c, _ as d, x as f, s as g, m as h, g as i, l, p as m, h as n, c as o, b as p, v as r, d as s, a as t, y as u };
