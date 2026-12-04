import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, useSearchParams } from 'react-router'
import { writeWithCSRF } from '../../api/client'
import { useSession } from '../../auth/useSession'
import { canManageAssignments, projectProblem, workspaceProjects } from '../../config/projectsConfig'
import { roleLabel } from '../../config/staffConfig'
import { ActionForm, StaffField, StaffPage, StaffResource } from '../staff/StaffUI'
import WorkspacePagination from '../../components/WorkspacePagination'
import AssignmentProjectPicker from './AssignmentProjectPicker'
import StartReport from '../reports/StartReport'

function AssignmentDialog({ onClose, children }) {
  const ref = useRef(null)
  useEffect(() => {
    const dialog = ref.current
    dialog.showModal()
    return () => dialog.close()
  }, [])
  function close() {
    if (!ref.current.querySelector('[aria-busy="true"]')) onClose()
  }
  return <dialog ref={ref} aria-labelledby="assignment-heading"
    className="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-lg text-[#0b2545] backdrop:bg-[#0b2545]/50 [&>form]:mb-0"
    onCancel={event => {
      event.preventDefault()
      close()
    }}>
    <button type="button" aria-label="Close dialog" onClick={close} className="absolute right-4 top-4 z-10 rounded bg-white px-2 text-xl">×</button>
    {children}
  </dialog>
}

function localToday() {
  const today = new Date()
  return [today.getFullYear(), String(today.getMonth() + 1).padStart(2, '0'), String(today.getDate()).padStart(2, '0')].join('-')
}

function AssignmentForm({ projects, onClose, onSaved }) {
  const [projectId, setProjectId] = useState('')
  const [staffId, setStaffId] = useState('')
  const [startDate, setStartDate] = useState(localToday)
  const project = projects.find(item => String(item.id) === projectId)
  function save(form, signal) {
    return writeWithCSRF(workspaceProjects + '/' + projectId + '/assignments', 'POST', {
      user_id: Number(staffId), started_at: startDate, finished_at: form.get('finished_at') || null,
    }, signal, { fieldMessages: true })
  }
  return <ActionForm label="Assign" submitDisabled={!project || !staffId || !startDate} onSave={save}
    onComplete={onSaved} onCancel={onClose} describeError={projectProblem}>
    <section className="staff-form-section">
      <h2 id="assignment-heading">Assign staff to a project</h2>
      <div className="grid gap-4">
        <AssignmentProjectPicker projects={projects} required value={projectId} onChange={selected => {
          setProjectId(selected ? String(selected.id) : '')
          setStaffId('')
        }} />
        <div className="grid gap-4 sm:grid-cols-2">
          <StaffField name="location" label="Location" readOnly value={project?.location || ''} placeholder={project ? 'Not recorded' : ''} />
          <StaffField name="main_contractor_name" label="Main contractor" readOnly value={project?.main_contractor_name || ''} placeholder={project ? 'Not recorded' : ''} />
          <StaffField name="started_at" label="Start date" type="date" required value={startDate} onChange={event => setStartDate(event.target.value)} />
          <StaffField name="finished_at" label="End date (optional)" type="date" min={startDate || undefined} />
        </div>
        {project ? <StaffResource path={workspaceProjects + '/' + project.id + '/available-staff'} describeError={projectProblem}>{staff =>
          <StaffField label="Staff member" name="user_id" required value={staffId} onChange={event => setStaffId(event.target.value)}>
            <option value="">{staff.length ? 'Select a staff member' : 'No available staff'}</option>
            {staff.map(person => <option key={person.id} value={person.id}>{person.name} — {roleLabel(person.role)}</option>)}
          </StaffField>}</StaffResource> :
          <StaffField label="Staff member" name="user_id" disabled><option>Select a project first</option></StaffField>}
      </div>
    </section>
  </ActionForm>
}

function AssignmentPeriodForm({ row, finishing, onClose, onSaved }) {
  const [project, setProject] = useState(row.project)
  const [start, setStart] = useState(row.started_at || row.assigned_at)
  const needsEnd = finishing || row.status === 'closed'
  const today = localToday()
  const defaultEnd = finishing ? (start > today ? start : today) : row.finished_at || ''

  function save(form, signal) {
    const fields = { finished_at: form.get('finished_at') || null }
    if (finishing) fields.status = 'closed'
    else {
      fields.started_at = start
      if (project.id !== row.project_id) fields.project_id = project.id
    }
    return writeWithCSRF(workspaceProjects + '/assignments/' + row.id, 'PATCH', fields, signal, { fieldMessages: true })
  }

  return <ActionForm label={finishing ? 'Finish assignment' : 'Save assignment'} submitDisabled={!project} onSave={save}
    onComplete={onSaved} onCancel={onClose} describeError={projectProblem}>
    <section className="staff-form-section">
      <h2 id="assignment-heading">{finishing ? 'Finish assignment' : 'Edit assignment'}</h2>
      <p className="mb-4">{row.user.name}{finishing && ' · ' + row.project.name}</p>
      {!finishing && <StaffResource path={workspaceProjects + '/assignment-projects?available_to=' + row.user_id} describeError={projectProblem}>
        {options => <div className="mb-4">
          <AssignmentProjectPicker projects={[row.project, ...options.filter(option => option.id !== row.project.id)]}
            required value={project ? String(project.id) : ''} onChange={setProject} />
          {project && <p className="staff-hint">{[project.location, project.main_contractor_name].filter(Boolean).join(' · ')}</p>}
        </div>}
      </StaffResource>}
      <div className="grid gap-4 sm:grid-cols-2">
        <StaffField name="started_at" label="Start date" type="date" required readOnly={finishing}
          value={start} onChange={event => setStart(event.target.value)} />
        <StaffField name="finished_at" label={needsEnd ? 'End date' : 'End date (optional)'} type="date"
          min={start} required={needsEnd} defaultValue={defaultEnd} />
      </div>
    </section>
  </ActionForm>
}

export default function DailyReportAssignments() {
  const { user } = useSession()
  const [params, setParams] = useSearchParams()
  const requested = Number(params.get('page'))
  const page = Number.isSafeInteger(requested) && requested > 0 ? requested : 1
  const [creating, setCreating] = useState(false)
  const [period, setPeriod] = useState(null)
  const [removing, setRemoving] = useState(null)
  const [revision, setRevision] = useState(0)
  const manages = canManageAssignments(user.role)
  const personal = user.role === 'technician'
  const staffId = manages && /^[1-9]\d*$/.test(params.get('user_id')) ? params.get('user_id') : null
  const pageLink = number => '?page=' + number + (staffId ? '&user_id=' + staffId : '')

  function saved() {
    if (creating && page !== 1) setParams(staffId ? { user_id: staffId } : {})
    setCreating(false)
    setPeriod(null)
    setRemoving(null)
    setRevision(value => value + 1)
  }

  return <StaffPage title={personal ? 'My assignments' : 'Daily Report Assignments'} action={manages &&
    <button type="button" className="staff-primary" aria-haspopup="dialog" onClick={() => setCreating(true)}>Assign staff</button>}>
    <StaffResource key={user.id + ':' + revision} path={workspaceProjects + '/assignments' + pageLink(page) + '&per_page=10'} describeError={projectProblem}>{result => {
      if (page > result.last_page) return <Navigate replace to={pageLink(Math.max(1, result.last_page))} />
      return <>
        {staffId && <div className="staff-section-heading">
          <h2>{result.data[0] ? 'Assignments for ' + result.data[0].user.name : 'Staff member assignments'}</h2>
          <Link to="?page=1">All assignments</Link>
        </div>}
        {result.data.length ? <ul aria-label="Project assignments">{result.data.map(row =>
          <li key={row.id} className="staff-card">
            <div className="staff-section-heading">
              <div className="flex flex-wrap items-center gap-2">
                <h2><Link to={'../projects/' + row.project.id}>{row.project.name}</Link></h2>
                <span className="project-badge">{row.status === 'closed' ? 'Finished' : 'Active'}</span>
              </div>
              {manages && (row.user.role !== 'management' || user.role === 'admin') &&
                <div className="flex flex-wrap items-center gap-3">
                  <button type="button" className="staff-secondary" aria-haspopup="dialog"
                    onClick={() => setPeriod({ row, finishing: false })}>Edit assignment</button>
                  {row.status !== 'closed' && <button type="button" className="staff-primary" aria-haspopup="dialog"
                    onClick={() => setPeriod({ row, finishing: true })}>Finish assignment</button>}
                  <button type="button" aria-haspopup="dialog" aria-label={`Remove ${row.user.name} from ${row.project.name}`}
                    onClick={() => setRemoving(row)}>Remove</button>
                </div>}
              {personal && row.status === 'open' && <StartReport projectId={row.project.id} />}
            </div>
            {!personal && <p className="font-semibold">{manages && !staffId && row.user.role === 'technician'
              ? <Link to={'?user_id=' + row.user.id}>{row.user.name}</Link> : row.user.name} · {roleLabel(row.user.role)}</p>}
            {row.project.location && <p>{row.project.location}</p>}
            {row.project.main_contractor_name && <p>Main contractor · {row.project.main_contractor_name}</p>}
            <p className="mt-2 text-sm">{row.started_at || row.assigned_at}{row.finished_at && ' – ' + row.finished_at}</p>
          </li>)}</ul> : <p className="staff-card">{personal ? 'You have no assignments yet.' : staffId ? 'No assignments for this staff member.' : 'No staff assignments yet.'}</p>}
        <WorkspacePagination result={result} pageLink={pageLink} label="Assignment pages" />
      </>
    }}</StaffResource>
    {creating && <AssignmentDialog onClose={() => setCreating(false)}>
      <StaffResource path={workspaceProjects + '/assignment-projects'} describeError={projectProblem}>{projects =>
        <AssignmentForm projects={projects} onClose={() => setCreating(false)} onSaved={saved} />}</StaffResource>
    </AssignmentDialog>}
    {period && <AssignmentDialog onClose={() => setPeriod(null)}>
      <AssignmentPeriodForm {...period} onClose={() => setPeriod(null)} onSaved={saved} />
    </AssignmentDialog>}
    {removing && <AssignmentDialog onClose={() => setRemoving(null)}>
      <ActionForm label="Remove assignment" destructive onCancel={() => setRemoving(null)} describeError={projectProblem}
        onComplete={saved} onSave={(_, signal) => writeWithCSRF(
          workspaceProjects + '/' + removing.project_id + '/assignments/' + removing.user_id, 'DELETE', undefined, signal)}>
        <h2 id="assignment-heading">Remove assignment?</h2>
        <p>Remove {removing.user.name} from {removing.project.name}?</p>
      </ActionForm>
    </AssignmentDialog>}
  </StaffPage>
}
