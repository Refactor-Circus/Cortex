import { AtriumIntegrationError as e, atriumStatus as t, useAtriumIntegration as n } from "@refactor-circus/atrium";
import { ref as r, shallowRef as i } from "vue";
// src/components/cortex.ts
function a(e) {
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
function o(e) {
	return e ? {
		owner_type: e.owner_type,
		owner_id: e.owner_id
	} : {};
}
function s(e) {
	return e?.owner_type && e.owner_id ? {
		owner_type: e.owner_type,
		owner_id: e.owner_id
	} : null;
}
function c(e) {
	return e ? `${e.owner_type}:${e.owner_id}` : "";
}
function l(e) {
	return e ? `?${new URLSearchParams(o(e)).toString()}` : "";
}
function u(e, t) {
	return `/cortex/virtual-agents/${encodeURIComponent(e)}${l(t)}`;
}
function d(e, t) {
	return `/cortex/run?${new URLSearchParams({
		agent: `virtual:${e}`,
		...o(t)
	}).toString()}`;
}
async function f(e) {
	try {
		return h(await e.GET("/settings-summary")).data.can_list_all_owners === !0;
	} catch {
		return !1;
	}
}
async function p(e, t) {
	return t ? o(t) : await f(e) ? { all_owners: "true" } : {};
}
function m() {
	return n("cortex").client;
}
function h(t) {
	if (!t.response.ok) throw new e(t.response.status, t.error);
	return t.data;
}
function g(e) {
	return e;
}
function _(e) {
	let n = m(), a = i(null), o = r(!0), s = r(!1), c = r(null);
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
function v() {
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
export { c as a, g as c, _ as d, u as f, a as i, m as l, h as n, s as o, d as p, p as r, o as s, f as t, v as u };
