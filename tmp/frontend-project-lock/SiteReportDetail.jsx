import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { documentUrl, request } from '../../api/client'
import { changedFields } from '../../api/staff'
import { useSession } from '../../auth/useSession'
import SignatureBoard from '../../components/SignatureBoard'
import { FieldErrors, StaffField, StaffPage, StaffResource } from '../staff/StaffUI'
import { canReviewReports, declaration, reportProblem, reportsPath, reportTime, savedSignaturePng, statuses, writeReport } from './reportApi'
import ReportFiles from './ReportFiles'

const representativeFields = [
  ['representative_name', 'Site representative’s name'], ['representative_position', 'Position'],
  ['representative_phone', 'Phone number (optional)'],
]
const projectKeys = ['project_id', 'project_name', 'project_location', 'main_contractor_name']

function ReportForm({ report, setReport, refresh }) {
  const navigate = useNavigate()
  const { user, finishLogout } = useSession()
  const editable = report.status === 'draft' && user.role === 'technician' && user.id === report.employee_id
  const canApprove = report.status === 'submitted' && canReviewReports(user.role) && user.id !== report.employee_id
  const [edits, setEdits] = useState({})
  const [drawing, setDrawing] = useState(undefined)
  const [signing, setSigning] = useState(false)
  const [confirmed, setConfirmed] = useState(report.declaration_confirmed)
  const savedSignature = report.files.find(file => file.category === 'signature')
  const showSaved = savedSignature && (!editable || drawing === undefined)
  const signed = Boolean(drawing || showSaved)
  const project = report.project
  const [errors, setErrors] = useState({})
  const [fileErrors, setFileErrors] = useState({})
  const [notice, setNotice] = useState('')
  const [problem, setProblem] = useState('')
  const [action, setAction] = useState('')
  const [pending, setPending] = useState(null)
  const [needsReload, setNeedsReload] = useState(false)
  const fileJob = useRef(null)
  const actionLock = useRef(false)
  const controller = useRef(null)
  const form = useRef(null)
  const focusErrors = useRef(false)
  const path = '/' + report.id

  useEffect(() => {
    controller.current = new AbortController()
    return () => controller.current.abort()
  }, [])
  useEffect(() => {
    if (focusErrors.current) {
      form.current?.querySelector('[aria-invalid="true"]')?.focus()
      focusErrors.current = false
    }
  }, [errors])

  function change(key, value) {
    setEdits(previous => ({ ...previous, [key]: value }))
    setErrors(previous => Object.fromEntries(Object.entries(previous).filter(([name]) => name !== key)))
    setNotice('')
  }

  function handleError(error) {
    if (controller.current.signal.aborted) return
    if (error.status === 401) finishLogout()
    else if (error.status === 409) refresh()
    else setProblem(reportProblem(error))
  }

  async function reloadDetail() {
    try {
      const { data } = await request(reportsPath + path, { signal: controller.current.signal })
      setReport(data)
      setNeedsReload(false)
      return true
    } catch (error) {
      setNeedsReload(true)
      handleError(error)
      return false
    }
  }

  function changeFiles(category, uploads, removal) {
    if (!editable || fileJob.current || actionLock.current || needsReload) return
    const signal = controller.current.signal
    setProblem('')
    setNotice('')
    setFileErrors(previous => ({ ...previous, [category]: undefined }))
    async function run() {
      let filename = removal?.original_name
      try {
        if (removal) {
          setPending({ category, message: 'Removing ' + filename + '…' })
          await writeReport(path + '/files/' + removal.id, 'DELETE', undefined, signal)
          setReport(previous => ({ ...previous, files: previous.files.filter(file => file.id !== removal.id) }))
        } else {
          const rejected = []
          for (const file of uploads) {
            filename = file.name
            setPending({ category, message: 'Uploading ' + filename + '…' })
            const body = new FormData()
            body.set('category', category)
            body.set('file', file)
            let data
            try {
              const response = await writeReport(path + '/files', 'POST', body, signal)
              data = response.data
            } catch (error) {
              if (!error.errors && error.status !== 413) throw error
              const reason = error.errors ? Object.values(error.errors).flat().join(' ') : reportProblem(error)
              rejected.push(filename + ' — ' + reason)
              setFileErrors(previous => ({ ...previous, [category]: [...rejected] }))
              continue
            }
            setReport(previous => ({ ...previous, files: [...previous.files.filter(saved => saved.id !== data.id), data] }))
            setErrors(previous => ({ ...previous, [category]: undefined }))
          }
          return rejected.length === 0
        }
        return true
      } catch (error) {
        if (signal.aborted) return false
        if (error.status === 401 || error.status === 409) handleError(error)
        else {
          const messages = error.errors ? Object.values(error.errors).flat().join(' ') : reportProblem(error)
          setFileErrors(previous => ({ ...previous, [category]: [filename + ' — ' + messages] }))
          if (!error.status || error.status >= 500 || error.status < 300) {
            if (await reloadDetail()) setNotice('Check the saved files before retrying.')
          }
        }
        return false
      } finally {
        fileJob.current = null
        if (!signal.aborted) setPending(null)
      }
    }
    fileJob.current = run()
  }

  async function perform(event) {
    event.preventDefault()
    const next = event.nativeEvent.submitter?.value || 'save'
    if (actionLock.current || needsReload || signing || (next === 'approve' ? !canApprove : !editable)) return
    if (next === 'submit' && (!signed || !confirmed)) return
    if (next === 'delete' && (fileJob.current || !window.confirm('Delete draft report #' + report.id + ' and its attachments? This cannot be undone.'))) return
    actionLock.current = true
    setAction(next)
    setNotice('')
    setProblem('')
    setErrors({})
    const signal = controller.current.signal
    try {
      if (next === 'delete') {
        await writeReport(path, 'DELETE', undefined, signal)
        navigate('..', { replace: true, state: { notice: 'Draft report deleted.' } })
        return
      }
      const pendingFiles = fileJob.current
      if (next !== 'approve') {
        const changes = changedFields(next === 'save' ? { ...edits, declaration_confirmed: confirmed } : edits, report)
        if (Object.keys(changes).length) {
          const { data } = await writeReport(path, 'PATCH', changes, signal)
          // File requests may finish on either side of this PATCH response.
          setReport(previous => pendingFiles ? { ...data, files: previous.files } : data)
          setEdits({})
        }
      }
      if (next === 'save') {
        if (pendingFiles && !await pendingFiles) return
        if (drawing) {
          const body = new FormData()
          body.set('category', 'signature')
          body.set('file', drawing)
          const { data } = await writeReport(path + '/files', 'POST', body, signal)
          setReport(previous => ({ ...previous, files: [...previous.files.filter(file => file.category !== 'signature'), data] }))
          setDrawing(undefined)
        } else if (drawing === null && savedSignature) {
          await writeReport(path + '/files/' + savedSignature.id, 'DELETE', undefined, signal)
          setReport(previous => ({ ...previous, files: previous.files.filter(file => file.id !== savedSignature.id) }))
          setDrawing(undefined)
        }
        setNotice('Draft saved.')
      }
      else {
        if (pendingFiles && !await pendingFiles) return
        signal.throwIfAborted()
        let body
        if (next === 'submit') {
          body = new FormData()
          body.set('signature', drawing || await savedSignaturePng(savedSignature, signal), 'signature.png')
          body.set('declaration_confirmed', '1')
        }
        const { data } = await writeReport(path + '/' + next, 'POST', body, signal)
        setReport(data)
        setNotice(next === 'approve' ? 'Report approved.' : 'Report submitted.')
      }
    } catch (error) {
      if (signal.aborted) return
      const fields = { ...error.errors }
      if (fields.file && next === 'save') fields.signature = fields.file
      const projectMessages = projectKeys.flatMap(key => fields[key] || [])
      if (projectMessages.length) fields.project_id = projectMessages
      focusErrors.current = Object.keys(fields).length > 0
      setErrors(fields)
      if (error.status === 409) await reloadDetail()
      else handleError(error)
    } finally {
      actionLock.current = false
      if (!signal.aborted) setAction('')
    }
  }

  function field([name, label]) {
    return <StaffField key={name} name={name} label={label} type={name === 'representative_phone' ? 'tel' : 'text'}
      maxLength={name === 'representative_phone' ? 50 : 255} readOnly={!editable}
      value={(editable && Object.hasOwn(edits, name) ? edits[name] : report[name]) ?? ''}
      onChange={event => change(name, event.target.value || null)} />
  }

  function changeSignature(file) {
    setDrawing(file)
    setErrors(previous => ({ ...previous, signature: undefined }))
  }

  const signatureLabel = 'Foreman or site engineer’s signature'
  return <>
    <section className="staff-card">
      <div className="staff-section-heading">
        <h2>Report record</h2><span className="project-badge">{statuses[report.status]}</span>
      </div>
      <dl className="staff-grid">
        <div><dt>Technician</dt><dd>{report.technician_name || '—'}</dd></div>
        <div><dt>Employee ID</dt><dd>{report.employee_id}</dd></div>
        <div><dt>Report date and time</dt><dd><time dateTime={report.created_at}>{reportTime(report.created_at)}</time></dd></div>
        {report.submitted_at && <div><dt>Submitted</dt><dd>{reportTime(report.submitted_at)}</dd></div>}
        {report.approver_name && <div><dt>Approved by</dt><dd>{report.approver_name}</dd></div>}
        {report.approved_at && <div><dt>Approval time</dt><dd>{reportTime(report.approved_at)}</dd></div>}
      </dl>
      {report.pdf_url && <div className="staff-actions"><a className="staff-secondary" href={documentUrl(report.pdf_url)}
        target="_blank" rel="noreferrer">Open {statuses[report.status].toLowerCase()} PDF</a></div>}
    </section>
    <form className="staff-card staff-form" ref={form} onSubmit={perform} aria-busy={Boolean(action)}>
      <fieldset disabled={Boolean(action)}>
        <FieldErrors errors={errors}>
          <section className="staff-form-section">
            <h2>Project</h2>
            <dl className="staff-grid my-4">
              <div><dt>Project name</dt><dd>{project?.name || '—'}</dd></div>
              <div><dt>Location</dt><dd>{project?.location || '—'}</dd></div>
              <div><dt>Main contractor</dt><dd>{project?.main_contractor_name || '—'}</dd></div>
            </dl>
            {editable && !project && <p className="staff-hint">This draft has no linked project. Start a new report from <Link to="/staff/daily-report-assignments">My assignments</Link>.</p>}
            {errors.project_id && <p className="staff-field-error" role="alert">{errors.project_id.join(' ')}</p>}
          </section>
          <section className="staff-form-section">
            <h2>Site representative</h2><div className="staff-grid">{representativeFields.map(field)}</div>
          </section>
          <ReportFiles files={report.files} editable={editable} busy={Boolean(action) || needsReload} pending={pending}
            errors={errors} fileErrors={fileErrors}
            onUpload={(category, files) => changeFiles(category, files)} onRemove={file => changeFiles(file.category, [], file)} />
          <section className="staff-form-section">
            <h2>Signature &amp; Declaration</h2>
            {showSaved ? <div className="staff-field mb-4">
              <span className="font-semibold">{signatureLabel}</span>
              <img className="w-full max-h-72 rounded border border-[#8c98a4] bg-white object-contain"
                src={documentUrl(savedSignature.view_url)} alt={signatureLabel} />
              {editable && <button type="button" className="staff-secondary self-end" onClick={() => changeSignature(null)}>Clear</button>}
            </div> : editable && <SignatureBoard label={signatureLabel} disabled={Boolean(action) || needsReload}
              onChange={changeSignature} onPending={setSigning} />}
            {errors.signature && <p className="staff-field-error" role="alert">{errors.signature.join(' ')}</p>}
            <StaffField name="declaration_confirmed" label={declaration} type="checkbox" checked={editable ? confirmed : report.declaration_confirmed}
              disabled={!editable} onChange={event => {
                setConfirmed(event.target.checked)
                setErrors(previous => ({ ...previous, declaration_confirmed: undefined }))
                setNotice('')
              }} />
          </section>
        </FieldErrors>
        {problem && <p role="alert" className="staff-error">{problem}</p>}
        {needsReload && <button type="button" onClick={reloadDetail}>Refresh saved files</button>}
        {notice && <p role="status" className="staff-notice mt-4">{notice}</p>}
        {(editable || canApprove) && <div className="staff-actions staff-form-actions">
          {editable ? <>
            <button type="submit" value="save" className="staff-secondary" disabled={needsReload || signing}>{action === 'save' ? 'Saving…' : 'Save draft'}</button>
            <button type="submit" value="submit" className="staff-primary" disabled={needsReload || signing || !signed || !confirmed}>{action === 'submit' ? 'Submitting…' : 'Submit report'}</button>
            <button type="submit" value="delete" formNoValidate className="staff-danger" disabled={needsReload || signing || Boolean(pending)}>{action === 'delete' ? 'Deleting…' : 'Delete draft'}</button>
          </> : <button type="submit" value="approve" className="staff-primary">{action === 'approve' ? 'Approving…' : 'Approve'}</button>}
        </div>}
      </fieldset>
    </form>
  </>
}

export default function SiteReportDetail() {
  const { reportId } = useParams()
  return <StaffPage title={'Daily Site Report #' + reportId} action={<Link to="..">Back to reports</Link>}>
    {/^[1-9]\d*$/.test(reportId) ? <StaffResource path={reportsPath + '/' + reportId} describeError={reportProblem}>
      {(report, refresh, setReport) => <ReportForm report={report} setReport={setReport} refresh={refresh} />}
    </StaffResource> : <p className="staff-card" role="alert">This report is unavailable.</p>}
  </StaffPage>
}
