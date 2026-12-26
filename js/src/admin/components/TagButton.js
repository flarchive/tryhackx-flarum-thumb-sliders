import classList from 'flarum/common/utils/classList';

export default function tagButton({ name, color, chosen, marked, onclick }) {
  return (
    <button
      type="button"
      className={classList('ThumbSliders-tag', { 'is-chosen': chosen, 'is-marked': marked })}
      style={{ '--tag-color': color || 'var(--control-color)' }}
      aria-pressed={chosen ? 'true' : 'false'}
      onclick={onclick}
    >
      {name}
    </button>
  );
}
