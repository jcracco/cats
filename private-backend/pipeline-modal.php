<?php /* _pipeline-modal.php — included by index.php. Never open directly. */ ?>
// ── LoginModal ────────────────────────────────────────────────────────────────
function LoginModal({ onSuccess, onClose, hint=null }) {
  const [user, setUser] = useState("");
  const [pass, setPass] = useState("");
  const [err,  setErr]  = useState("");
  const [busy, setBusy] = useState(false);

  const submit = async () => {
    if (!user||!pass) return;
    setBusy(true); setErr("");
    try {
      await api("login","POST",{username:user,password:pass});
      onSuccess();
    } catch { setErr("Invalid username or password."); }
    setBusy(false);
  };

  useEffect(()=>{
    const h=e=>{if(e.key==="Escape")onClose();};
    window.addEventListener("keydown",h); return()=>window.removeEventListener("keydown",h);
  },[]);

  return (
    <>
      <div className="modal-backdrop" onClick={onClose} />
      <div className="login-modal">
        <div style={{ fontSize:10,letterSpacing:5,color:"var(--eyebrow)",textTransform:"uppercase",fontWeight:600,marginBottom:8 }}>CATS</div>
        <h2 style={{ fontSize:20,fontWeight:700,color:"var(--text-primary)",marginBottom:16 }}>Login</h2>
        {hint}
        <FormField label="Username">
          <input className="form-input" value={user} onChange={e=>setUser(e.target.value)} onKeyDown={e=>e.key==="Enter"&&submit()} autoFocus />
        </FormField>
        <FormField label="Password">
          <input className="form-input" type="password" value={pass} onChange={e=>setPass(e.target.value)} onKeyDown={e=>e.key==="Enter"&&submit()} />
        </FormField>
        {err && <div style={{ fontSize:11,color:"#f87171",marginBottom:10 }}>{err}</div>}
        <div className="modal-actions">
          <button className="btn-primary" onClick={submit} disabled={busy}>
            {busy?"Checking…":"Login"}
          </button>
          <button className="btn-secondary" onClick={onClose}>Cancel</button>
        </div>
      </div>
    </>
  );
}

// ── DeleteConfirm ─────────────────────────────────────────────────────────────
function DeleteConfirm({ label, onConfirm, onCancel }) {
  const [val, setVal] = useState("");
  return (
    <>
      <div className="modal-backdrop delete-backdrop" onClick={onCancel} style={{ background:"rgba(0,0,0,0.7)",zIndex:600 }} />
      <div className="delete-confirm">
        <h3 className="delete-confirm-title">Delete {label}?</h3>
        <p className="delete-confirm-desc">
          This will permanently delete this entry and all linked data. Type <strong style={{ color:"var(--text-primary)" }}>DELETE</strong> to confirm.
        </p>
        <input className="form-input" value={val} onChange={e=>setVal(e.target.value)} placeholder="Type DELETE" style={{ marginBottom:14 }} />
        <div className="modal-actions">
          <button className="btn-danger" disabled={val!=="DELETE"} onClick={onConfirm}>Delete</button>
          <button className="btn-secondary" onClick={onCancel}>Cancel</button>
        </div>
      </div>
    </>
  );
}

// ── LookupDropdown ────────────────────────────────────────────────────────────
// Loads options from the get_options API and supports inline "Add new" entry.
function LookupDropdown({ type, value, onChange, placeholder="Select…" }) {
  const [options,  setOptions]  = useState([]);
  const [adding,   setAdding]   = useState(false);
  const [newName,  setNewName]  = useState("");
  const [saving,   setSaving]   = useState(false);

  useEffect(() => {
    api("get_options","GET",null,{type}).then(setOptions).catch(()=>{});
  }, [type]);

  const submitNew = async () => {
    const name = newName.trim();
    if (!name || saving) return;
    setSaving(true);
    try {
      await api("add_option","POST",{type,name});
      const updated = await api("get_options","GET",null,{type});
      setOptions(updated);
      onChange(name);
      setAdding(false);
      setNewName("");
    } catch(e) { alert("Could not add option: "+e.message); }
    setSaving(false);
  };

  if (adding) {
    return (
      <div style={{ display:"flex",gap:6,alignItems:"center" }}>
        <input className="form-input" style={{ flex:1 }} value={newName}
          onChange={e=>setNewName(e.target.value)} placeholder="Enter name…" autoFocus
          onKeyDown={e=>{ if(e.key==="Enter"){ e.preventDefault(); submitNew(); } if(e.key==="Escape"){ setAdding(false); setNewName(""); } }} />
        <button className="btn-primary" style={{ fontSize:11,padding:"5px 10px",whiteSpace:"nowrap" }}
          onClick={submitNew} disabled={saving||!newName.trim()}>{saving?"…":"Add"}</button>
        <button className="btn-secondary" style={{ fontSize:11,padding:"5px 10px" }}
          onClick={()=>{ setAdding(false); setNewName(""); }}>✕</button>
      </div>
    );
  }

  // Ensure current value shows even if options haven't loaded yet
  const opts = value && !options.includes(value) ? [value, ...options] : options;
  return (
    <select className="form-select" value={value}
      onChange={e=>{ if(e.target.value==="__add_new__") setAdding(true); else onChange(e.target.value); }}>
      <option value="">{placeholder}</option>
      {opts.map(o=><option key={o} value={o}>{o}</option>)}
      <option value="__add_new__">+ Add new…</option>
    </select>
  );
}

// ── AppModal ──────────────────────────────────────────────────────────────────
// defaultTab: "info" | "interview"
// initialForm: optional prefill for a new application (used by Copy)
// copiedFrom:  label of the source application, shown in the header when copying
// onCopy(prefill, label): parent opens a new prefilled AppModal
function AppModal({ appId, isAuth, onClose, onSaved, onDeleted, onCopy, initialForm=null, copiedFrom=null, defaultTab="info" }) {
  const isNew = appId === null;
  const isMobile = useIsMobile();
  useVisualViewportVars(isMobile);
  const [tab, setTab]         = useState(defaultTab);
  const [editing, setEditing] = useState(isNew);
  const [busy, setBusy]       = useState(false);
  const [saving, setSaving]   = useState(false);
  const [delConf, setDelConf] = useState(false);
  const [showJD, setShowJD]   = useState(isNew);
  const [copiedJD, setCopiedJD] = useState(false);
  const [formError, setFormError] = useState("");

  const emptyForm = () => ({
    date_applied: localToday(), date_posted:"", date_start:"",
    company:"", via_recruiting_firm:false, recruiting_firm:"",
    job_title:"", location_type:"Remote", location_detail:"", days_onsite:"",
    source:"", referrer_name:"", applied_through:"", resume_version:"", rating:"",
    status:"Applied", job_id:"", job_link:"", dashboard_link:"",
    salary_requested:"", salary_listed:"", salary_type:"Yearly",
    contacts:"", notes:"", job_description:"",
    cover_letter:false, has_outreach:false, outreach_notes:"", has_referral:false,
  });
  const [form, setForm] = useState(()=>initialForm ? {...emptyForm(), ...initialForm} : emptyForm());
  const sf = (k,v) => setForm(f=>({...f,[k]:v}));

  // Copy for re-applying to the same company. Keeps company-level info,
  // resets date/status, clears anything specific to the posting or this attempt.
  const buildCopy = () => ({
    company:form.company, via_recruiting_firm:form.via_recruiting_firm, recruiting_firm:form.recruiting_firm,
    job_title:form.job_title,
    location_type:form.location_type, location_detail:form.location_detail, days_onsite:form.days_onsite,
    applied_through:form.applied_through, dashboard_link:form.dashboard_link, contacts:form.contacts,
    has_referral:form.has_referral, referrer_name:form.referrer_name,
    notes:`Previously applied to ${form.job_title} on ${form.date_applied}`,
  });

const STATUS_TO_TL = {
    "Applied":"pending", "Interviewing":"pending", "Offer":"pending",
    "Accepted":"rejected", "Not Selected":"rejected", "No Answer":"rejected",
    "Rejected":"rejected", "Withdrawn":"rejected", "Ghosted":"ghosted",
  };
  const TL_TO_STATUS = { "pending":"Interviewing", "ghosted":"Ghosted", "rejected":"Rejected" };

  const setStatus = s => {
    sf("status", s);
    const newTl = STATUS_TO_TL[s] || "pending";
    if (timelineId) setTlStatus(newTl);
    // Closed date lives on the application too, so set it with or without a timeline
    if (newTl === "rejected") { if (!closedDate) setClosedDate(localToday()); }
    else setClosedDate("");
    if (s === "Offer" && !offerDate) { setOfferDate(localToday()); setShowOffer(true); }
  };
  // outcome: "pending" | "Ghosted" | "Rejected" | "Withdrawn" | "Accepted"
  const setTlStatusSync = outcome => {
    if (outcome === "Ghosted") {
      setTlStatus("ghosted"); setClosedDate("");
      sf("status", "Ghosted");
    } else if (outcome === "pending") {
      setTlStatus("pending"); setClosedDate("");
      if (!["Offer","Accepted"].includes(form.status)) sf("status", "Interviewing");
    } else {
      setTlStatus("rejected");
      if (!closedDate) setClosedDate(localToday());
      sf("status", outcome);
    }
  };

  // Timeline state
  const [stages, setStages]     = useState([]);
  const [timelineId, setTlId]   = useState(null);
  // Timeline close/reopen/ghosted state — stored on the timeline entry
  const [tlStatus, setTlStatus]     = useState("pending"); // "pending" | "rejected" | "ghosted"
  const [closedDate, setClosedDate] = useState("");
  const [offerDate, setOfferDate]   = useState("");
  const [offerNotes, setOfferNotes] = useState("");
  const [showOffer, setShowOffer]   = useState(false);

  useEffect(()=>{
    if (isNew) return;
    setBusy(true);
    api("application","GET",null,{id:appId}).then(d=>{
      const a = d.application;
      setForm({
        date_applied:a.date_applied||"", date_posted:a.date_posted||"", date_start:a.date_start||"", company:a.company||"",
        via_recruiting_firm:!!a.via_recruiting_firm, recruiting_firm:a.recruiting_firm||"",
        job_title:a.job_title||"", location_type:a.location_type||"Remote",
        location_detail:a.location_detail||"", days_onsite:a.days_onsite||"",
        source:a.source||"", referrer_name:a.referrer_name||"", applied_through:a.applied_through||"",
        resume_version:a.resume_version||"", rating:a.rating??'',
        status:a.status||"Applied", job_id:a.job_id||"",
        job_link:a.job_link||"", dashboard_link:a.dashboard_link||"",
        salary_requested:a.salary_requested||"", salary_listed:a.salary_listed||"",
        salary_type:a.salary_type||"Yearly", contacts:a.contacts||"",
        notes:a.notes||"", job_description:a.job_description||"",
        cover_letter:!!a.cover_letter, has_outreach:!!a.has_outreach, outreach_notes:a.outreach_notes||"",
        has_referral:!!a.has_referral,
      });
      if (a.date_closed) setClosedDate(a.date_closed);
      if (d.timeline) {
        const t = d.timeline;
        setTlId(t.id);
        // Determine timeline status
        if (t.date_closed) { setTlStatus("rejected"); setClosedDate(t.date_closed); }
        else if (!t.pending) { setTlStatus("ghosted"); }
        else                 { setTlStatus("pending"); }
        if (t.offer_date)  { setOfferDate(t.offer_date); setShowOffer(true); }
        if (t.offer_notes) setOfferNotes(t.offer_notes);
        setStages([
          { _type:"screening",
            date_recruiter:t.date_recruiter||"", recruiter_name:t.recruiter_name||"",
            date_screening:t.date_screening||"", screener_name:t.screener_name||"",
            screening_type:t.screening_type||"", overall_number:t.screening_overall_number||null },
          ...(d.rounds||[]).map(r=>({
            _type:"round", id:r.id, round_order:r.round_order,
            interview_date:r.interview_date||"", interview_type:r.interview_type||"",
            interviewer:r.interviewer||"", notes:r.notes||"",
            is_final_round:!!r.is_final_round, overall_number:r.overall_number||null,
          }))
        ]);
      }
      setBusy(false);
    }).catch(()=>setBusy(false));
  },[appId]);

  useEffect(()=>{
    const h=e=>{ if(e.key==="Escape"&&!delConf) onClose(); };
    window.addEventListener("keydown",h); return()=>window.removeEventListener("keydown",h);
  },[delConf]);

  const save = async () => {
    const needFirm  = form.via_recruiting_firm;
    const companyOk = needFirm ? form.recruiting_firm.trim() : form.company.trim();
    const titleOk   = form.job_title.trim();
    if (!companyOk || !titleOk) {
      setFormError(
        !companyOk && !titleOk ? "Company and Job Title are required."
          : !companyOk ? (needFirm ? "Recruiting Firm is required." : "Company is required.")
          : "Job Title is required."
      );
      return;
    }
    setFormError("");
    setSaving(true);
    try {
      const body = {...form, date_closed:closedDate||null, via_recruiting_firm:form.via_recruiting_firm?1:0, cover_letter:form.cover_letter?1:0, has_outreach:form.has_outreach?1:0, has_referral:form.has_referral?1:0};
      if (isNew) {
        const res = await api("application_add","POST",body);
        onSaved&&onSaved(res.id);
      } else {
        await api("application_update","POST",body,{id:appId});
        // Save timeline if it exists
        if (timelineId && stages.length>0 && stages[0]._type==="screening") {
          const s = stages[0];
          const isPending  = tlStatus==="pending";
          const isGhosted  = tlStatus==="ghosted";
          const isRejected = tlStatus==="rejected";
          await api("timeline_update","POST",{
            company:   form.via_recruiting_firm ? form.recruiting_firm : form.company,
            position:  form.job_title,
            rating:    form.rating||null,
            date_applied:   form.date_applied,
            date_recruiter: s.date_recruiter||null,
            recruiter_name: s.recruiter_name||null,
            date_screening: s.date_screening||null,
            screener_name:  s.screener_name||null,
            screening_type: s.screening_type||null,
            pending:        isPending ? 1 : 0,
            date_closed:    isRejected ? (closedDate||null) : null,
            offer_date:     offerDate||null,
            offer_notes:    offerNotes||null,
          },{id:timelineId});
          // Save rounds
          for (const r of stages.filter(x=>x._type==="round")) {
            if (r.interview_date) {
              await api("round_save","POST",{
                timeline_id:    timelineId,
                round_order:    r.round_order,
                interview_date: r.interview_date,
                interview_type: r.interview_type||null,
                interviewer:    r.interviewer||null,
                notes:          r.notes||null,
                is_final_round: r.is_final_round||false,
              });
            }
          }
        }
        onSaved&&onSaved(appId);
      }
    } catch(e) { alert("Save failed: "+e.message); }
    setSaving(false);
  };

  const doDelete = async () => {
    await api("application_delete","POST",null,{id:appId});
    onDeleted&&onDeleted();
  };

  const addRound = () => {
    const maxOrder = Math.max(0,...stages.filter(s=>s._type==="round").map(s=>s.round_order));
    setStages(s=>[...s,{_type:"round",round_order:maxOrder+1,interview_date:"",interview_type:"",interviewer:"",notes:"",is_final_round:false}]);
  };
  const updateStage = (i,k,v) => setStages(s=>{ const n=[...s]; n[i]={...n[i],[k]:v}; return n; });
  const hasTl = !!timelineId;

  // Enter in a single-line field saves (textareas keep Enter for new lines;
  // buttons keep their own Enter; inputs that handle Enter themselves call preventDefault)
  const onFormKeyDown = e => {
    if (e.key !== "Enter" || e.defaultPrevented || e.nativeEvent.isComposing) return;
    if (!(editing || isNew) || saving || delConf) return;
    const tag = e.target.tagName;
    if (tag !== "INPUT" && tag !== "SELECT") return;
    e.preventDefault();
    save();
  };

  if (busy) return (
    <>
      <div className="modal-backdrop" onClick={onClose} />
      <div className="app-modal modal-fixed-height" style={{ display:"flex",alignItems:"center",justifyContent:"center" }}>
        <span className="muted">LOADING…</span>
      </div>
    </>
  );

  return (
    <>
      <div className="modal-backdrop" onClick={onClose} />
      <div className="app-modal modal-fixed-height" onKeyDown={onFormKeyDown}>

        {/* Header — fixed, never scrolls */}
        {isMobile ? (
          /* Mobile header: title + close on one row, status + Copy/Edit below; Delete lives in the edit footer */
          <div className="modal-header modal-header-mobile">
            <div className="mh-title-row">
              <h2>{isNew ? "Add Application" : (editing ? "Edit Application" : (form.company||"Application"))}</h2>
              <button className="modal-close" onClick={onClose} aria-label="Close">✕</button>
            </div>
            {!isNew && !editing && (
              <div className="mh-sub-row">
                <StatusBadge status={form.status} />
                {isAuth && (
                  <div className="mh-acts">
                    {onCopy && <button className="btn-secondary" title="Start a new application prefilled from this one" onClick={()=>onCopy(buildCopy(), `${form.company||form.recruiting_firm} — ${form.job_title}`)}>Copy</button>}
                    <button className="btn-secondary" onClick={()=>setEditing(true)}>Edit</button>
                  </div>
                )}
              </div>
            )}
            {isNew && copiedFrom && <div style={{ fontSize:11,color:"var(--text-muted)" }}>Copied from {copiedFrom} — review before saving</div>}
          </div>
        ) : (
        <div className="modal-header">
          <div>
            <h2 style={{ fontSize:16,fontWeight:700,color:"var(--text-primary)",marginBottom:4 }}>
              {isNew ? "Add Application" : (editing ? "Edit Application" : (form.company||"Application"))}
            </h2>
            {!isNew && !editing && <StatusBadge status={form.status} />}
            {isNew && copiedFrom && <div style={{ fontSize:11,color:"var(--text-muted)" }}>Copied from {copiedFrom} — review before saving</div>}
          </div>
          <div style={{ display:"flex",gap:8,alignItems:"center" }}>
            {isAuth && !isNew && !editing && onCopy && <button className="btn-secondary" style={{ fontSize:11,padding:"5px 10px",letterSpacing:0.5 }} title="Start a new application prefilled from this one" onClick={()=>onCopy(buildCopy(), `${form.company||form.recruiting_firm} — ${form.job_title}`)}>Copy</button>}
            {isAuth && !isNew && !editing && <button className="btn-secondary" style={{ fontSize:11,padding:"5px 10px",letterSpacing:0.5 }} onClick={()=>setEditing(true)}>Edit</button>}
            {isAuth && !isNew && <button className="btn-danger" style={{ fontSize:11,padding:"5px 10px",letterSpacing:0.5 }} onClick={()=>setDelConf(true)}>Delete</button>}
            <button className="modal-close" onClick={onClose}>✕</button>
          </div>
        </div>
        )}

        {/* Status picker — fixed, above tabs, edit mode only */}
        {editing && !isNew && (
          <div className="modal-status-pick" style={{ padding:"0 28px 14px", borderBottom:"1px solid var(--border)" }}>
            <div style={{ display:"flex", flexWrap:"wrap", gap:7, alignItems:"center" }}>
              {[form.status, ...(STATUS_TRANSITIONS[form.status]||[])].map(s => {
                const cfg = STATUS_CONFIG[s];
                const active = form.status === s;
                return (
                  <button key={s} onClick={()=>{ if(!active) setStatus(s); }}
                    className={`badge ${cfg.cls}`}
                    style={{ cursor:active?"default":"pointer", fontFamily:"inherit", opacity:active?1:0.55, boxShadow:active?"0 0 0 2px currentColor":"none", transform:active?"scale(1.05)":"scale(1)", transition:"all 0.12s" }}>
                    {cfg.label}
                  </button>
                );
              })}
            </div>
            {form.status==="Interviewing" && !hasTl && (
              <div style={{ fontSize:10,color:"#34d399",marginTop:8 }}>→ A timeline entry will be created automatically on save</div>
            )}
          </div>
        )}

        {/* Tabs — fixed */}
        <div className="modal-tabs">
          <button className={`modal-tab-btn ${tab==="info"?"active":""}`} onClick={()=>setTab("info")}>{isMobile ? "Application" : "Application Info"}</button>
          <button className={`modal-tab-btn ${tab==="interview"?"active":""}`} onClick={()=>setTab("interview")}>{isMobile ? "Interviews" : "Interview Info"}</button>
        </div>

        {/* Scrollable content area */}
        <div className="modal-body">

          {/* ── Application Info Tab ──────────────────────────────────────── */}
          {tab==="info" && (
            <div>
              {(editing||isNew) && (
                <label className="form-checkbox-label">
                  <input type="checkbox" checked={form.via_recruiting_firm} onChange={e=>sf("via_recruiting_firm",e.target.checked)} />
                  Applied through a recruiting firm
                </label>
              )}
              {form.via_recruiting_firm && (editing||isNew) && (
                <FormField label="Recruiting Firm *">
                  <input className="form-input" value={form.recruiting_firm} onChange={e=>sf("recruiting_firm",e.target.value)} />
                </FormField>
              )}

              <div className="form-row">
                <FormField label={form.via_recruiting_firm?"Company (optional)":"Company *"}>
                  {editing||isNew
                    ? <input className="form-input" value={form.company} onChange={e=>sf("company",e.target.value)} />
                    : <span style={{ fontSize:13,color:"var(--text-primary)",fontWeight:600 }}>{form.company||"—"}{form.via_recruiting_firm&&form.recruiting_firm&&<span style={{ fontSize:11,color:"var(--text-muted)",marginLeft:6 }}>via {form.recruiting_firm}</span>}</span>}
                </FormField>
                <FormField label="Job Title *">
                  {editing||isNew
                    ? <input className="form-input" value={form.job_title} onChange={e=>sf("job_title",e.target.value)} />
                    : <span style={{ fontSize:13,color:"var(--text-active)" }}>{form.job_title}</span>}
                </FormField>
              </div>

              <div className="form-row-3">
                <FormField label="Date Posted">
                  {editing||isNew
                    ? <input className="form-input" type="date" value={form.date_posted} max={form.date_applied||undefined} onChange={e=>sf("date_posted",e.target.value)} />
                    : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>{form.date_posted||"—"}</span>}
                </FormField>
                <FormField label="Date Applied *">
                  {editing||isNew
                    ? <input className="form-input" type="date" value={form.date_applied} onChange={e=>sf("date_applied",e.target.value)} />
                    : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>{form.date_applied}</span>}
                  {(() => {
                    const d = daysBetween(form.date_posted, form.date_applied);
                    if (d === null) return null;
                    return <div style={{ fontSize:11,color:d<0?"#f87171":"var(--text-muted)",marginTop:4 }}>
                      {d < 0 ? "Before posting date?" : d === 0 ? "Same day as posted" : `${d} day${d===1?"":"s"} after posting`}
                    </div>;
                  })()}
                </FormField>
                <FormField label="Rating (0–100)">
                  {editing||isNew
                    ? <input className="form-input" type="number" min={0} max={100} value={form.rating} onChange={e=>sf("rating",e.target.value)} />
                    : (form.rating !== '' && form.rating !== null && form.rating !== undefined
                        ? <span style={{ display:"inline-block",fontSize:13,fontWeight:700,color:rc(form.rating),background:rb(form.rating),padding:"2px 10px",borderRadius:4 }}>{form.rating}</span>
                        : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>—</span>)}
                </FormField>
              </div>

              {!isNew && STATUS_TO_TL[form.status]==="rejected" && (
                <div className="form-row-3">
                  <FormField label="Closed Date">
                    {editing
                      ? <input className="form-input" type="date" value={closedDate} min={form.date_applied||undefined} onChange={e=>setClosedDate(e.target.value)} />
                      : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>{closedDate||"—"}</span>}
                    {(() => {
                      const d = daysBetween(form.date_applied, closedDate);
                      if (d === null) return null;
                      return <div style={{ fontSize:11,color:d<0?"#f87171":"var(--text-muted)",marginTop:4 }}>
                        {d < 0 ? "Before date applied?" : d === 0 ? "Same day as applied" : `${d} day${d===1?"":"s"} after applying`}
                      </div>;
                    })()}
                  </FormField>
                  {/* Start date: informational only, not a timeline step */}
                  {form.status==="Accepted" && (
                    <FormField label="Start Date">
                      {editing
                        ? <input className="form-input" type="date" value={form.date_start} min={closedDate||undefined} onChange={e=>sf("date_start",e.target.value)} />
                        : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>{form.date_start||"—"}</span>}
                      {(() => {
                        const d = daysBetween(closedDate, form.date_start);
                        if (d === null) return null;
                        return <div style={{ fontSize:11,color:d<0?"#f87171":"var(--text-muted)",marginTop:4 }}>
                          {d < 0 ? "Before acceptance?" : d === 0 ? "Same day as accepted" : `${d} day${d===1?"":"s"} after accepting`}
                        </div>;
                      })()}
                    </FormField>
                  )}
                </div>
              )}

              <div className="form-row">
                <FormField label="Source">
                  {editing||isNew ? (
                    <LookupDropdown type="sources" value={form.source} onChange={v=>sf("source",v)} />
                  ) : form.source ? (() => {
                      const sc = SOURCE_COLORS[form.source];
                      return <span className="source-pill" style={sc?{background:sc.bg,color:sc.color,borderColor:sc.border}:{}}>{form.source}</span>;
                    })() : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>—</span>}
                </FormField>
                <FormField label="Applied Through">
                  {editing||isNew
                    ? <LookupDropdown type="applied_through_options" value={form.applied_through} onChange={v=>sf("applied_through",v)} />
                    : <span style={{ fontSize:13,color:"var(--text-secondary)" }}>{form.applied_through||"—"}</span>}
                </FormField>
              </div>

              <FormField label="Location">
                {editing||isNew ? (
                  <div>
                    <div className="form-radio-group" style={{ marginBottom:8 }}>
                      {["Remote","Hybrid","Onsite"].map(v=>(
                        <label key={v} className="form-radio-label">
                          <input type="radio" checked={form.location_type===v} onChange={()=>sf("location_type",v)} /> {v}
                        </label>
                      ))}
                    </div>
                    {(form.location_type==="Hybrid"||form.location_type==="Onsite") && (
                      <div className="form-row">
                        <input className="form-input" placeholder="Location" value={form.location_detail} onChange={e=>sf("location_detail",e.target.value)} />
                        {form.location_type==="Hybrid" && (
                          <input className="form-input" placeholder="Days onsite (optional)" value={form.days_onsite} onChange={e=>sf("days_onsite",e.target.value)} />
                        )}
                      </div>
                    )}
                  </div>
                ) : (
                  <span style={{ fontSize:13,color:"var(--text-secondary)" }}>
                    {form.location_type}{form.location_detail?` — ${form.location_detail}`:""}
                    {form.location_type==="Hybrid"&&form.days_onsite?` (${form.days_onsite} days)`:""}
                  </span>
                )}
              </FormField>


              {/* Compensation */}
              <div className="modal-section">
                <div className="modal-section-title">Compensation</div>
                <div className="form-row-3">
                  <FormField label="Salary Requested">
                    {editing||isNew ? <input className="form-input" value={form.salary_requested} onChange={e=>sf("salary_requested",e.target.value)} placeholder="e.g. 130000" /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{form.salary_requested||"—"}</span>}
                  </FormField>
                  <FormField label="Salary Listed">
                    {editing||isNew ? <input className="form-input" value={form.salary_listed} onChange={e=>sf("salary_listed",e.target.value)} placeholder="e.g. 120–140K" /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{form.salary_listed||"—"}</span>}
                  </FormField>
                  <FormField label="Type">
                    {editing||isNew
                      ? <select className="form-select" value={form.salary_type} onChange={e=>sf("salary_type",e.target.value)}><option>Yearly</option><option>Hourly</option></select>
                      : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{form.salary_type}</span>}
                  </FormField>
                </div>
              </div>

              {/* Application boosters — cover letter, outreach, referral */}
              {(editing||isNew) && (
                <div style={{ marginBottom:12 }}>
                  <label className="form-checkbox-label">
                    <input type="checkbox" checked={form.cover_letter} onChange={e=>sf("cover_letter",e.target.checked)} />
                    Cover letter included
                  </label>
                  <label className="form-checkbox-label" style={{ marginTop:6 }}>
                    <input type="checkbox" checked={form.has_outreach} onChange={e=>{ sf("has_outreach",e.target.checked); if(!e.target.checked) sf("outreach_notes",""); }} />
                    Outreach performed
                  </label>
                  {form.has_outreach && (
                    <input className="form-input" style={{ marginTop:6 }} value={form.outreach_notes} onChange={e=>sf("outreach_notes",e.target.value)} placeholder="Name(s) and channel — e.g. Jane Smith via LinkedIn" />
                  )}
                  <label className="form-checkbox-label" style={{ marginTop:6 }}>
                    <input type="checkbox" checked={form.has_referral} onChange={e=>{ sf("has_referral",e.target.checked); if(!e.target.checked) sf("referrer_name",""); }} />
                    Referred by someone
                  </label>
                  {form.has_referral && (
                    <input className="form-input" style={{ marginTop:6 }} value={form.referrer_name} onChange={e=>sf("referrer_name",e.target.value)} placeholder="Who referred you?" />
                  )}
                </div>
              )}
              {!editing && !isNew && (form.cover_letter || form.has_outreach || form.has_referral) && (
                <div style={{ marginBottom:12,fontSize:12,color:"var(--text-secondary)" }}>
                  {form.cover_letter && <div>✓ Cover letter included</div>}
                  {form.has_outreach && <div>✓ Outreach{form.outreach_notes ? ` — ${form.outreach_notes}` : ""}</div>}
                  {form.has_referral && <div>✓ Referred{form.referrer_name ? ` — ${form.referrer_name}` : ""}</div>}
                </div>
              )}

              {/* Details */}
              <div className="modal-section">
                <div className="modal-section-title">Details</div>
                <div className="form-row">
                  <FormField label="Resume Version">
                    {editing||isNew
                      ? <LookupDropdown type="resume_versions" value={form.resume_version} onChange={v=>sf("resume_version",v)} placeholder="—" />
                      : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{form.resume_version||"—"}</span>}
                  </FormField>
                  <FormField label="Job ID">
                    {editing||isNew ? <input className="form-input" value={form.job_id} onChange={e=>sf("job_id",e.target.value)} /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{form.job_id||"—"}</span>}
                  </FormField>
                </div>
                <div className="form-row">
                  <FormField label="Job Link">
                    {editing||isNew
                      ? <input className="form-input" type="url" value={form.job_link} onChange={e=>sf("job_link",e.target.value)} />
                      : form.job_link ? <a href={form.job_link?.match(/^https?:\/\//) ? form.job_link : "#"} target="_blank" rel="noreferrer" style={{ fontSize:12,color:"#60a5fa" }}>Open ↗</a> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>—</span>}
                  </FormField>
                  <FormField label="Dashboard Link">
                    {editing||isNew
                      ? <input className="form-input" type="url" value={form.dashboard_link} onChange={e=>sf("dashboard_link",e.target.value)} />
                      : form.dashboard_link ? <a href={form.dashboard_link?.match(/^https?:\/\//) ? form.dashboard_link : "#"} target="_blank" rel="noreferrer" style={{ fontSize:12,color:"#60a5fa" }}>Open ↗</a> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>—</span>}
                  </FormField>
                </div>
                {isAuth && (
                  <FormField label="Contacts">
                    {editing||isNew ? <input className="form-input" value={form.contacts} onChange={e=>sf("contacts",e.target.value)} placeholder="Names and roles" /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{form.contacts||"—"}</span>}
                  </FormField>
                )}
                {isAuth && (
                  <FormField label="Notes">
                    {editing||isNew ? <textarea className="form-textarea" value={form.notes} onChange={e=>sf("notes",e.target.value)} /> : <div style={{ fontSize:12,color:"var(--text-secondary)",lineHeight:1.6,whiteSpace:"pre-wrap" }}>{form.notes||"—"}</div>}
                  </FormField>
                )}
                {/* Job Description — collapsed by default, toggle to show */}
                {isAuth && (
                  <div>
                    <div style={{ display:"flex", gap:8, alignItems:"center", marginBottom:8 }}>
                      <button className="btn-ghost" style={{ fontSize:11 }} onClick={()=>setShowJD(v=>!v)}>
                        {showJD ? "▲ Hide Job Description" : "▼ Show Job Description"}
                      </button>
                      {form.job_description && (
                        <button className="btn-ghost" style={{ fontSize:11 }} onClick={()=>{
                          navigator.clipboard.writeText(form.job_description)
                            .then(()=>{ setCopiedJD(true); setTimeout(()=>setCopiedJD(false), 2000); })
                            .catch(()=>{});
                        }}>
                          {copiedJD ? "✓ Copied!" : "⎘ Copy JD"}
                        </button>
                      )}
                    </div>
                    {showJD && (editing||isNew
                      ? <textarea className="form-textarea" style={{ minHeight:160 }} value={form.job_description} onChange={e=>sf("job_description",e.target.value)} placeholder="Paste full job description here…" />
                      : <div style={{ fontSize:12,color:"var(--text-secondary)",lineHeight:1.7,whiteSpace:"pre-wrap",background:"var(--pill-bg)",padding:"10px 12px",borderRadius:6,maxHeight:320,overflowY:"auto" }}>{form.job_description||"No job description saved."}</div>
                    )}
                  </div>
                )}
              </div>

            </div>
          )}

          {/* ── Interview Info Tab ────────────────────────────────────────── */}
          {tab==="interview" && (
            <div>
              {!hasTl && (
                <div style={{ padding:"20px 0",textAlign:"center" }}>
                  <div style={{ fontSize:12,color:"var(--text-muted)",marginBottom:8 }}>No interview information yet.</div>
                  {isAuth && <div style={{ fontSize:11,color:"var(--text-dim)" }}>Set status to Interviewing in Application Info to create a timeline entry.</div>}
                </div>
              )}

              {hasTl && (
                <>
                  {/* ── Stages ───────────────────────────────────────────── */}
                  {stages.map((s,i)=>(
                    <div key={i} className="stage-row">
                      <div className="stage-label" style={{ display:"flex",justifyContent:"space-between",alignItems:"center" }}>
                        <span>{s._type==="screening" ? "Screening" : `Round ${s.round_order}`}</span>
                        {s.overall_number && <span style={{ textTransform:"none",letterSpacing:0,fontWeight:400,color:"var(--text-dim)" }}>Interview #{s.overall_number}</span>}
                      </div>
                      {s._type==="screening" ? (
                        <div>
                          <div className="form-row">
                            <FormField label="Recruiter Contact Date">
                              {editing ? <input className="form-input" type="date" value={s.date_recruiter} onChange={e=>updateStage(i,"date_recruiter",e.target.value)} /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.date_recruiter||"—"}</span>}
                            </FormField>
                            {isAuth && (
                              <FormField label="Recruiter Name">
                                {editing ? <input className="form-input" value={s.recruiter_name} onChange={e=>updateStage(i,"recruiter_name",e.target.value)} /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.recruiter_name||"—"}</span>}
                              </FormField>
                            )}
                          </div>
                          <div className="form-row">
                            <FormField label="Screening Date">
                              {editing ? <input className="form-input" type="date" value={s.date_screening} onChange={e=>updateStage(i,"date_screening",e.target.value)} /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.date_screening||"—"}</span>}
                            </FormField>
                            <FormField label="Screening Type">
                              {editing
                                ? <select className="form-select" value={s.screening_type} onChange={e=>updateStage(i,"screening_type",e.target.value)}>
                                    <option value="">—</option>
                                    {INTERVIEW_TYPES.map(t=><option key={t} value={t}>{t}</option>)}
                                  </select>
                                : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.screening_type||"—"}</span>}
                            </FormField>
                            {isAuth && (
                              <FormField label="Screener Name">
                                {editing ? <input className="form-input" value={s.screener_name} onChange={e=>updateStage(i,"screener_name",e.target.value)} /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.screener_name||"—"}</span>}
                              </FormField>
                            )}
                          </div>
                        </div>
                      ) : (
                        <div>
                          <div className="form-row">
                            <FormField label="Date">
                              {editing ? <input className="form-input" type="date" value={s.interview_date} onChange={e=>updateStage(i,"interview_date",e.target.value)} /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.interview_date||"—"}</span>}
                            </FormField>
                            <FormField label="Type">
                              {editing
                                ? <select className="form-select" value={s.interview_type} onChange={e=>updateStage(i,"interview_type",e.target.value)}>
                                    <option value="">—</option>
                                    {INTERVIEW_TYPES.map(t=><option key={t} value={t}>{t}</option>)}
                                  </select>
                                : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.interview_type||"—"}</span>}
                            </FormField>
                          </div>
                          {isAuth && (
                            <FormField label="Interviewer(s)">
                              {editing ? <input className="form-input" value={s.interviewer} onChange={e=>updateStage(i,"interviewer",e.target.value)} placeholder="Names and titles" /> : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{s.interviewer||"—"}</span>}
                            </FormField>
                          )}
                          {isAuth && (
                            <FormField label="Notes">
                              {editing ? <textarea className="form-textarea" style={{ minHeight:60 }} value={s.notes} onChange={e=>updateStage(i,"notes",e.target.value)} /> : <div style={{ fontSize:12,color:"var(--text-secondary)",lineHeight:1.6 }}>{s.notes||"—"}</div>}
                            </FormField>
                          )}
                          {/* Final round checkbox — only on last round */}
                          {i === stages.length - 1 && (
                            <label className="form-checkbox-label" style={{ marginTop:6 }}>
                              <input type="checkbox"
                                checked={!!s.is_final_round}
                                onChange={e=>updateStage(i,"is_final_round",e.target.checked)}
                                disabled={!editing}
                              />
                              <span style={{ color: s.is_final_round ? "#fbbf24" : "var(--text-muted)", fontWeight: s.is_final_round ? 600 : 400 }}>
                                ★ Final Round
                              </span>
                            </label>
                          )}
                        </div>
                      )}
                    </div>
                  ))}

                  {isAuth && editing && <button className="btn-ghost" onClick={addRound}>+ Add Round</button>}

                  {/* ── Offer card ────────────────────────────────────────── */}
                  {isAuth && (showOffer || offerDate) && (
                    <div className="modal-section">
                      <div className="modal-section-title">Offer</div>
                      <FormField label="Offer Date">
                        {editing
                          ? <input className="form-input" type="date" value={offerDate} onChange={e=>{ setOfferDate(e.target.value); if(e.target.value) sf("status","Offer"); }} />
                          : <span style={{ fontSize:12,color:"var(--text-secondary)" }}>{offerDate||"—"}</span>}
                      </FormField>
                      <FormField label="Offer Notes">
                        {editing
                          ? <textarea className="form-textarea" value={offerNotes} onChange={e=>setOfferNotes(e.target.value)} placeholder="Compensation details, conditions…" />
                          : <div style={{ fontSize:12,color:"var(--text-secondary)",lineHeight:1.6,whiteSpace:"pre-wrap" }}>{offerNotes||"—"}</div>}
                      </FormField>
                    </div>
                  )}
                  {isAuth && editing && !showOffer && !offerDate && (
                    <button className="btn-ghost" style={{ marginTop:4 }} onClick={()=>{ setShowOffer(true); setOfferDate(localToday()); sf("status","Offer"); }}>+ Add Offer</button>
                  )}

                  {/* ── Process status ────────────────────────────────────── */}
                  {isAuth && (
                    <div className="modal-section">
                      <div className="modal-section-title">Process Status</div>
                      {(()=>{
                        const isClosed = tlStatus !== "pending";
                        const outcomes = [["Rejected","✕ Rejected","#f87171"],["Ghosted","◌ Ghosted","#a78bfa"],["Withdrawn","— Withdrawn","#94a3b8"],["Accepted","✓ Accepted","#4ade80"]];
                        return (<>
                          <div style={{ display:"flex",gap:8,marginBottom:isClosed?8:0 }}>
                            {[["pending","● Active","#3b82f6"],[null,"✕ Closed","#f87171"]].map(([k,l,c])=>{
                              const active = k==="pending" ? !isClosed : isClosed;
                              return (
                                <button key={l}
                                  onClick={()=>{ if(isAuth&&editing){ if(k==="pending") setTlStatusSync("pending"); else if(!isClosed) setTlStatusSync("Rejected"); } }}
                                  style={{ padding:"6px 14px",borderRadius:6,fontSize:11,cursor:editing?"pointer":"default",fontFamily:"inherit",
                                    border:`1px solid ${active?c:"var(--border)"}`,
                                    background:active?`${c}20`:"transparent",
                                    color:active?c:"var(--text-muted)",
                                    transition:"all 0.12s" }}>
                                  {l}
                                </button>
                              );
                            })}
                          </div>
                          {isClosed && (
                            <div style={{ display:"flex",gap:6,flexWrap:"wrap",marginBottom:10 }}>
                              {outcomes.map(([outcome,l,c])=>{
                                const active = outcome==="Ghosted" ? tlStatus==="ghosted" : (tlStatus==="rejected" && form.status===outcome);
                                return (
                                  <button key={outcome}
                                    onClick={()=>{ if(isAuth&&editing) setTlStatusSync(outcome); }}
                                    style={{ padding:"4px 10px",borderRadius:5,fontSize:11,cursor:editing?"pointer":"default",fontFamily:"inherit",
                                      border:`1px solid ${active?c:"var(--border)"}`,
                                      background:active?`${c}20`:"transparent",
                                      color:active?c:"var(--text-muted)",
                                      transition:"all 0.12s" }}>
                                    {l}
                                  </button>
                                );
                              })}
                            </div>
                          )}
                        </>);
                      })()}
                      {tlStatus==="rejected" && editing && (
                        <FormField label="Closed Date">
                          <input className="form-input" type="date" value={closedDate} onChange={e=>setClosedDate(e.target.value)} />
                        </FormField>
                      )}
                      {tlStatus==="rejected" && !editing && closedDate && (
                        <div style={{ fontSize:12,color:"var(--text-secondary)",marginTop:4 }}>Closed: {closedDate}</div>
                      )}
                      {tlStatus==="ghosted" && (
                        <div style={{ fontSize:11,color:"var(--text-muted)",marginTop:4 }}>
                          Ghosted dot will appear 14 days after last activity on timeline.
                        </div>
                      )}
                    </div>
                  )}

                </>
              )}
            </div>
          )}
        </div>{/* end modal-body */}

        {/* Sticky footer — save/cancel, visible in edit mode regardless of active tab */}
        {(editing || isNew) && (
          <div className="modal-footer">
            <button className="btn-primary" onClick={save} disabled={saving}>
              {saving ? "Saving…" : (isNew ? "Add Application" : "Save Changes")}
            </button>
            {!isNew && <button className="btn-secondary" onClick={()=>{ setEditing(false); setFormError(""); }}>Cancel</button>}
            {formError && <span style={{ fontSize:11, color:"#f87171", marginLeft:4 }}>{formError}</span>}
            {isMobile && isAuth && !isNew && <button className="btn-danger" style={{ marginLeft:"auto" }} onClick={()=>setDelConf(true)}>Delete</button>}
          </div>
        )}
      </div>

      {delConf && <DeleteConfirm label="application" onConfirm={doDelete} onCancel={()=>setDelConf(false)} />}
    </>
  );
}

// ── ExportModal ───────────────────────────────────────────────────────────────
function ExportModal({ onClose }) {
  const EXPORT_FIELDS = [
    { key:'status',              label:'Status' },
    { key:'date_posted',         label:'Date Posted' },
    { key:'date_start',          label:'Start Date' },
    { key:'via_recruiting_firm', label:'Via Recruiting Firm' },
    { key:'recruiting_firm',     label:'Recruiting Firm' },
    { key:'location',            label:'Location' },
    { key:'days_onsite',         label:'Days Onsite' },
    { key:'source',              label:'Source' },
    { key:'applied_through',     label:'Applied Through' },
    { key:'resume_version',      label:'Resume Version' },
    { key:'rating',              label:'Rating' },
    { key:'job_id',              label:'Job ID' },
    { key:'job_link',            label:'Job Link' },
    { key:'dashboard_link',      label:'Dashboard Link' },
    { key:'salary_listed',       label:'Salary Listed' },
    { key:'salary_requested',    label:'Salary Requested' },
    { key:'salary_type',         label:'Salary Type' },
    { key:'cover_letter',        label:'Cover Letter' },
    { key:'has_outreach',        label:'Outreach' },
    { key:'outreach_notes',      label:'Outreach Notes' },
    { key:'has_referral',        label:'Referral' },
    { key:'referrer_name',       label:'Referrer Name' },
    { key:'contacts',            label:'Contacts' },
    { key:'notes',               label:'Notes' },
    { key:'job_description',     label:'Job Description' },
  ];

  const [fields, setFields]       = useState(()=>Object.fromEntries(EXPORT_FIELDS.map(f=>[f.key,true])));
  const [dateFrom, setDateFrom]   = useState(null);
  const [dateTo,   setDateTo]     = useState(null);
  const [fullExport, setFullExport] = useState(false);
  const [busy, setBusy]           = useState(false);

  useEffect(()=>{
    const h = e => { if (e.key==='Escape') onClose(); };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, []);

  const toggleField = key => setFields(f=>({...f,[key]:!f[key]}));

  const doExport = async () => {
    setBusy(true);
    try {
      const params = {};
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo)   params.date_to   = dateTo;
      const apps = await api('export', 'GET', null, params);

      const csvCell = v => {
        if (v===null||v===undefined) return '';
        const s = String(v);
        if (/[,"\n\r]/.test(s)) return '"' + s.replace(/"/g,'""') + '"';
        return s;
      };

      const headers = ['Date Applied','Company','Job Title'];
      EXPORT_FIELDS.forEach(f=>{ if (fields[f.key]) headers.push(f.label); });

      let maxRounds = 0;
      if (fullExport) {
        headers.push('Recruiter Date','Recruiter Name','Screening Date','Screener Name',
          'Screening Type','Offer Date','Offer Notes','Closed Date');
        maxRounds = apps.reduce((m,a)=>Math.max(m,(a.rounds||[]).length), 0);
        for (let i=1; i<=maxRounds; i++)
          headers.push(`Round ${i} Date`,`Round ${i} Type`,`Round ${i} Interviewer`);
      }

      const rows = apps.map(a => {
        const loc = a.location_type==='Remote'
          ? 'Remote'
          : `${a.location_type||'Remote'}${a.location_detail?` — ${a.location_detail}`:''}${a.location_type==='Hybrid'&&a.days_onsite?` (${a.days_onsite} days)`:''}`;

        const row = [a.date_applied||'', (a.company||a.recruiting_firm)||'', a.job_title||''];
        EXPORT_FIELDS.forEach(f => {
          if (!fields[f.key]) return;
          switch (f.key) {
            case 'via_recruiting_firm': row.push(a.via_recruiting_firm?'Yes':'No'); break;
            case 'cover_letter':        row.push(a.cover_letter?'Yes':'No'); break;
            case 'has_outreach':        row.push(a.has_outreach?'Yes':'No'); break;
            case 'has_referral':        row.push(a.has_referral?'Yes':'No'); break;
            case 'location':            row.push(loc); break;
            default:                    row.push(a[f.key]??'');
          }
        });

        if (fullExport) {
          row.push(
            a.date_recruiter||'', a.recruiter_name||'',
            a.date_screening||'', a.screener_name||'',
            a.screening_type||'', a.offer_date||'',
            a.offer_notes||'',    a.date_closed||''
          );
          for (let i=0; i<maxRounds; i++) {
            const r = (a.rounds||[])[i]||{};
            row.push(r.interview_date||'', r.interview_type||'', r.interviewer||'');
          }
        }

        return row.map(csvCell).join(',');
      });

      const csv = [headers.map(csvCell).join(','), ...rows].join('\r\n');
      const blob = new Blob(['﻿'+csv], {type:'text/csv;charset=utf-8;'});
      const url  = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url; link.download = `cats_export_${localToday()}.csv`;
      document.body.appendChild(link); link.click();
      document.body.removeChild(link); URL.revokeObjectURL(url);
      onClose();
    } catch(e) { alert('Export failed: '+e.message); }
    setBusy(false);
  };

  return (
    <>
      <div className="modal-backdrop" onClick={onClose} />
      <div className="export-modal">

        {/* Header */}
        <div className="modal-sm-header" style={{ flexShrink:0 }}>
          <h2 className="modal-sm-title">Export to CSV</h2>
          <button className="modal-close" onClick={onClose}>✕</button>
        </div>

        {/* Body */}
        <div className="export-modal-body">

          {/* Date range */}
          <div>
            <div className="export-section-label">Date Range (Applied)</div>
            <DateRangePicker dateFrom={dateFrom} setDateFrom={setDateFrom} dateTo={dateTo} setDateTo={setDateTo} />
          </div>

          {/* Export type */}
          <div>
            <div className="export-section-label">Export Type</div>
            <div style={{ display:'flex',gap:8 }}>
              {[[false,'Applications only'],[true,'Full export (includes timeline & rounds)']].map(([val,lbl])=>(
                <button key={String(val)} onClick={()=>setFullExport(val)}
                  style={{ padding:'6px 14px',borderRadius:6,fontSize:11,cursor:'pointer',fontFamily:'inherit',transition:'all 0.12s',
                    border:`1px solid ${fullExport===val?'#3b82f6':'var(--border)'}`,
                    background:fullExport===val?'rgba(59,130,246,0.12)':'transparent',
                    color:fullExport===val?'#60a5fa':'var(--text-secondary)' }}>
                  {lbl}
                </button>
              ))}
            </div>
          </div>

          {/* Fields */}
          <div>
            <div style={{ display:'flex',justifyContent:'space-between',alignItems:'center',marginBottom:8 }}>
              <div className="export-section-label" style={{ marginBottom:0 }}>Fields</div>
              <div style={{ display:'flex',gap:8 }}>
                <button className="btn-text" onClick={()=>setFields(Object.fromEntries(EXPORT_FIELDS.map(f=>[f.key,true])))}>ALL</button>
                <button className="btn-text" onClick={()=>setFields(Object.fromEntries(EXPORT_FIELDS.map(f=>[f.key,false])))}>NONE</button>
              </div>
            </div>
            {/* Mandatory — always on */}
            <div style={{ marginBottom:8 }}>
              {['Date Applied','Company','Job Title'].map(lbl=>(
                <label key={lbl} style={{ display:'inline-flex',alignItems:'center',gap:5,padding:'3px 8px',borderRadius:4,
                  fontSize:11,marginRight:4,marginBottom:4,opacity:0.55,cursor:'not-allowed',
                  background:'rgba(59,130,246,0.08)',border:'1px solid rgba(59,130,246,0.2)',color:'#93c5fd' }}>
                  <input type="checkbox" checked disabled style={{ cursor:'not-allowed' }} />
                  {lbl}
                </label>
              ))}
            </div>
            {/* Optional fields */}
            <div style={{ display:'flex',flexWrap:'wrap',gap:4 }}>
              {EXPORT_FIELDS.map(f=>(
                <label key={f.key} style={{ display:'inline-flex',alignItems:'center',gap:5,padding:'3px 8px',borderRadius:4,
                  fontSize:11,cursor:'pointer',transition:'all 0.1s',
                  background:fields[f.key]?'rgba(59,130,246,0.10)':'transparent',
                  border:`1px solid ${fields[f.key]?'rgba(59,130,246,0.3)':'var(--border)'}`,
                  color:fields[f.key]?'#93c5fd':'var(--text-secondary)' }}>
                  <input type="checkbox" checked={!!fields[f.key]} onChange={()=>toggleField(f.key)} style={{ cursor:'pointer' }} />
                  {f.label}
                </label>
              ))}
            </div>
          </div>
        </div>

        {/* Footer */}
        <div className="export-modal-footer">
          <button className="btn-primary" onClick={doExport} disabled={busy}>
            {busy?'Exporting…':'Export CSV'}
          </button>
          <button className="btn-secondary" onClick={onClose}>Cancel</button>
        </div>
      </div>
    </>
  );
}

// ── ShareModal ────────────────────────────────────────────────────────────────
function ShareModal({ onClose, initialToken, onTokenChange }) {
  const [token, setToken]   = useState(initialToken || null);
  const updateToken = (t) => { setToken(t); if (onTokenChange) onTokenChange(t); };
  const [busy,  setBusy]    = useState(false);
  const [copied, setCopied] = useState(false);
  const inputRef            = useRef(null);

  useEffect(()=>{
    const h=e=>{if(e.key==="Escape")onClose();};
    window.addEventListener("keydown",h); return()=>window.removeEventListener("keydown",h);
  },[]);

  const shareUrl = token
    ? window.location.origin + window.location.pathname + '?share=' + token
    : null;

  const generate = async () => {
    setBusy(true);
    try {
      const d = await api("generate_share_token","POST");
      updateToken(d.token);
    } catch { alert("Failed to generate share link."); }
    setBusy(false);
  };

  const revoke = async () => {
    if (!confirm("Revoke this share link? Anyone with the current link will lose access.")) return;
    setBusy(true);
    try {
      await api("revoke_share_token","POST");
      updateToken(null);
    } catch { alert("Failed to revoke share link."); }
    setBusy(false);
  };

  const copy = () => {
    if (!shareUrl) return;
    if (navigator.clipboard) {
      navigator.clipboard.writeText(shareUrl).then(()=>{ setCopied(true); setTimeout(()=>setCopied(false), 2000); });
    } else {
      inputRef.current.select();
      document.execCommand('copy');
      setCopied(true);
      setTimeout(()=>setCopied(false), 2000);
    }
  };

  return (
    <>
      <div className="modal-backdrop" onClick={onClose} />
      <div className="modal-sm">
        <div className="modal-sm-header">
          <h2 className="modal-sm-title">Share Pipeline</h2>
          <button className="modal-close" onClick={onClose}>✕</button>
        </div>
        <div className="modal-sm-body">
          {!token ? (
            <>
              <p className="modal-desc">
                Generate a read-only link that lets anyone view your pipeline — no login required.
              </p>
              <button className="btn-primary" onClick={generate} disabled={busy}>
                {busy ? "Generating…" : "Generate share link"}
              </button>
            </>
          ) : (
            <>
              <p className="modal-desc">
                Anyone with this link can view your pipeline in read-only mode.
              </p>
              <div className="share-url-row">
                <input
                  ref={inputRef}
                  className="share-url-input"
                  readOnly
                  value={shareUrl}
                  onClick={e=>e.target.select()}
                />
                <button className="btn-secondary" onClick={copy}>
                  {copied ? "Copied!" : "Copy"}
                </button>
              </div>
              <button className="btn-danger" onClick={revoke} disabled={busy}>
                {busy ? "Revoking…" : "Revoke link"}
              </button>
            </>
          )}
        </div>
      </div>
    </>
  );
}

// ── TimelineModal — kept for direct timeline add (no linked application) ──────
function TimelineModal({ entryId, isNew, onClose, onSaved, onDeleted }) {
  const [form, setForm]     = useState({ date_recruiter:"", date_screening:"", pending:true, date_closed:"" });
  const [rounds, setRounds] = useState([{interview_date:"",interview_type:"",interviewer:"",notes:""}]);
  const [saving, setSaving] = useState(false);
  const [delConf, setDelConf] = useState(false);
  const sf = (k,v) => setForm(f=>({...f,[k]:v}));

  useEffect(()=>{
    if (isNew) { setForm(f=>({...f,date_applied:localToday()})); return; }
    api("timeline_entry","GET",null,{id:entryId}).then(e=>{
      setForm({ date_recruiter:e.date_recruiter||"",
        date_screening:e.date_screening||"", pending:!!e.pending, date_closed:e.date_closed||"" });
      setRounds((e.rounds||[]).map(r=>({id:r.id,round_order:r.round_order,interview_date:r.interview_date||"",interview_type:r.interview_type||"",interviewer:r.interviewer||"",notes:r.notes||""})));
    });
  },[entryId,isNew]);

  useEffect(()=>{
    const h=e=>{if(e.key==="Escape"&&!delConf)onClose();};
    window.addEventListener("keydown",h); return()=>window.removeEventListener("keydown",h);
  },[delConf]);

  const save = async () => {
    setSaving(true);
    try {
      const body = { pending:form.pending?1:0, date_closed:form.date_closed||null, date_recruiter:form.date_recruiter||null, date_screening:form.date_screening||null };
      let tid = entryId;
      if (isNew) { const r = await api("timeline_add","POST",body); tid=r.id; }
      else await api("timeline_update","POST",body,{id:entryId});
      for (let i=0;i<rounds.length;i++) {
        const r=rounds[i];
        if (r.interview_date) {
          await api("round_save","POST",{ timeline_id:tid, round_order:i+1, interview_date:r.interview_date, interview_type:r.interview_type||null, interviewer:r.interviewer||null, notes:r.notes||null });
        }
      }
      onSaved&&onSaved(tid);
    } catch(e) { alert("Save failed: "+e.message); }
    setSaving(false);
  };

  const doDelete = async () => {
    await api("timeline_delete","POST",null,{id:entryId});
    onDeleted&&onDeleted();
  };

  const ur = (i,k,v) => setRounds(r=>{ const n=[...r]; n[i]={...n[i],[k]:v}; return n; });

  return (
    <>
      <div className="modal-backdrop" onClick={onClose} />
      <div className="app-modal">
        <div className="modal-header" style={{ flexShrink:0 }}>
          <h2 className="modal-sm-title">{isNew?"Add Timeline Entry":"Edit Timeline Entry"}</h2>
          <div style={{ display:"flex",gap:8 }}>
            {!isNew && <button className="btn-danger" style={{ fontSize:11,padding:"5px 10px",letterSpacing:0.5 }} onClick={()=>setDelConf(true)}>Delete</button>}
            <button className="modal-close" onClick={onClose}>✕</button>
          </div>
        </div>
        <div className="modal-body">
          <div style={{ fontSize:11,color:"var(--text-muted)",marginBottom:12 }}>Company, position, rating and date are managed in the Application Info tab.</div>
          <div className="form-row">
            <FormField label="Recruiter Contact"><input className="form-input" type="date" value={form.date_recruiter} onChange={e=>sf("date_recruiter",e.target.value)} /></FormField>
            <FormField label="Screening Date"><input className="form-input" type="date" value={form.date_screening} onChange={e=>sf("date_screening",e.target.value)} /></FormField>
          </div>
          <div className="modal-section">
            <div className="modal-section-title">Status</div>
            <div style={{ display:"flex",gap:10,marginBottom:12 }}>
              {[["pending","Active"],["closed","Closed"]].map(([k,l])=>(
                <button key={k} className={`pill ${(k==="pending"?form.pending:!form.pending)?"active":""}`} onClick={()=>sf("pending",k==="pending")}>{l}</button>
              ))}
            </div>
            {!form.pending && <FormField label="Closed Date"><input className="form-input" type="date" value={form.date_closed} onChange={e=>sf("date_closed",e.target.value)} /></FormField>}
          </div>
          <div className="modal-section">
            <div className="modal-section-title">Interview Rounds</div>
            {rounds.map((r,i)=>(
              <div key={i} className="stage-row">
                <div className="stage-label">Round {i+1}</div>
                <div className="form-row">
                  <FormField label="Date"><input className="form-input" type="date" value={r.interview_date} onChange={e=>ur(i,"interview_date",e.target.value)} /></FormField>
                  <FormField label="Type">
                    <select className="form-select" value={r.interview_type} onChange={e=>ur(i,"interview_type",e.target.value)}>
                      <option value="">—</option>
                      {INTERVIEW_TYPES.map(t=><option key={t} value={t}>{t}</option>)}
                    </select>
                  </FormField>
                </div>
                <FormField label="Interviewer(s)"><input className="form-input" value={r.interviewer} onChange={e=>ur(i,"interviewer",e.target.value)} /></FormField>
              </div>
            ))}
            <button className="btn-ghost" onClick={()=>setRounds(r=>[...r,{interview_date:"",interview_type:"",interviewer:"",notes:""}])}>+ Add Round</button>
          </div>
        </div>
        <div className="modal-footer">
          <button className="btn-primary" onClick={save} disabled={saving}>{saving?"Saving…":(isNew?"Add Entry":"Save Changes")}</button>
          <button className="btn-secondary" onClick={onClose}>Cancel</button>
        </div>
      </div>
      {delConf && <DeleteConfirm label="timeline entry" onConfirm={doDelete} onCancel={()=>setDelConf(false)} />}
    </>
  );
}