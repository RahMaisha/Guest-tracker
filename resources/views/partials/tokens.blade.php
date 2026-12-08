{{-- The design tokens, in one place.

     Included by every page that has its own <head>: the signed-in layout
     (layouts/app), the signed-out card layout (layouts/guest) and the login
     screen, which is a standalone page. Those three used to carry three
     copies of the palette in raw hex, which is how they drifted apart.

     Goes inside an existing <style> block. --}}
:root{
    /* ── Brand & ink ── */
    --brand:#1A5CCC;--brand-dark:#1348A8;--brand-mid:#2E6FD4;
    --brand-light:#EBF2FF;--brand-pale:#F4F8FF;--brand-border:#B3CEF5;
    --ink:#0D1B2E;--ink-2:#2E4057;--ink-3:#5E7490;--ink-4:#96AABF;
    --surface:#FFFFFF;--surface-2:#F5F7FB;--surface-3:#ECF0F6;
    --border:#DDE4EE;--border-light:#EEF2F8;

    /* ── Semantic surfaces. Every status colour in the app comes from
         here; no view should carry its own hex. ── */
    --success:#0D8A4E;--success-bg:#E8F7EF;--success-border:#9DDFC0;
    --danger:#C8292B;--danger-bg:#FEF1F1;--danger-bg-2:#FDE3E3;
    --danger-border:#F5C2C2;--danger-tint:#FFF5F5;
    --warning:#B45309;--warning-bg:#FEF3E2;--warning-border:#F0B429;
    --warning-tint:#FFF9EC;--warning-ink:#8A6420;
    --pink:#922E5E;--pink-bg:#FBEAF2;--pink-fill:#D4538A;--teal:#0D9488;
    --overlay:rgba(13,27,46,.45);

    /* ── Spacing scale. One ladder for every margin, padding and gap. ── */
    --s-1:4px;--s-2:8px;--s-3:12px;--s-4:16px;--s-5:24px;--s-6:32px;--s-7:40px;
    --gutter:var(--s-3);        /* the single grid gutter */
    --page-pad:20px;            /* the single page gutter */
    --w-form:800px;             /* forms and record pages */
    --w-slim:560px;             /* short single-column forms */

    /* ── Type scale ── */
    --fs-2xs:10px;--fs-xs:11px;--fs-sm:12.5px;--fs-md:13.5px;
    --fs-lg:15px;--fs-xl:17px;--fs-2xl:20px;--fs-3xl:24px;--fs-4xl:28px;

    /* ── Icon scale ── */
    --ic-2xs:10px;--ic-xs:11px;--ic-sm:13px;--ic-md:15px;
    --ic-lg:18px;--ic-xl:22px;--ic-2xl:24px;--ic-hero:36px;

    --sidebar-w:228px;--header-h:58px;
    --r-sm:6px;--r-md:10px;--r-lg:14px;--r-xl:18px;
    --shadow-sm:0 1px 3px rgba(13,27,46,.07),0 1px 2px rgba(13,27,46,.04);
    --shadow-md:0 4px 14px rgba(13,27,46,.09),0 2px 4px rgba(13,27,46,.05);
    --shadow-lg:0 12px 36px rgba(13,27,46,.12),0 4px 10px rgba(13,27,46,.06);
    --t:150ms cubic-bezier(.4,0,.2,1);
    --mono:'JetBrains Mono',monospace;
}
