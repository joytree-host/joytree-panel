import React from 'react';
import styled, { css } from 'styled-components/macro';
import tw from 'twin.macro';
import Spinner from '@/components/elements/Spinner';

interface Props {
    isLoading?: boolean;
    size?: 'xsmall' | 'small' | 'large' | 'xlarge';
    color?: 'green' | 'red' | 'primary' | 'grey';
    isSecondary?: boolean;
}

/**
 * Joytree button: identical to the buttons on the Joytree dashboard (10px radius, 40px tall, outlined neutral,
 * solid green primary, solid red danger). All colours come from --jt-btn-* in joytree-theme.css.
 */
const ButtonStyle = styled.button<Omit<Props, 'isLoading'>>`
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    min-height: 40px;
    padding: 0 16px;
    border-color: var(--jt-btn-border);
    border-radius: 10px;
    background: var(--jt-btn-bg);
    color: var(--jt-btn-fg);
    font: 500 14px/20px 'IBM Plex Sans', system-ui, sans-serif;
    letter-spacing: 0;
    text-transform: none;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: background-color 0.15s, border-color 0.15s, color 0.15s;

    &:hover:not(:disabled) {
        background: var(--jt-btn-hover-bg);
        border-color: var(--jt-btn-hover-border);
    }

    /* primary: the default solid button, also used for "green" */
    ${(props) =>
        !props.isSecondary &&
        (!props.color || props.color === 'primary' || props.color === 'green') &&
        css`
            background: var(--jt-btn-primary-bg);
            border-color: var(--jt-btn-primary-border);
            color: var(--jt-btn-primary-fg);
            font-weight: 600;

            &:hover:not(:disabled) {
                background: var(--jt-btn-primary-hover);
                border-color: var(--jt-btn-primary-border);
            }
        `};

    ${(props) =>
        !props.isSecondary &&
        props.color === 'red' &&
        css`
            background: var(--jt-btn-danger-bg);
            border-color: var(--jt-btn-danger-border);
            color: var(--jt-btn-danger-fg);
            font-weight: 600;

            &:hover:not(:disabled) {
                background: var(--jt-btn-danger-hover);
                border-color: var(--jt-btn-danger-border);
            }
        `};

    /* secondary = outlined; it fills with its colour on hover, like upstream */
    ${(props) =>
        props.isSecondary &&
        props.color === 'red' &&
        css`
            &:hover:not(:disabled) {
                background: var(--jt-btn-danger-bg);
                border-color: var(--jt-btn-danger-border);
                color: var(--jt-btn-danger-fg);
            }
        `};

    ${(props) =>
        props.isSecondary &&
        (props.color === 'primary' || props.color === 'green') &&
        css`
            &:hover:not(:disabled) {
                background: var(--jt-btn-primary-bg);
                border-color: var(--jt-btn-primary-border);
                color: var(--jt-btn-primary-fg);
            }
        `};

    ${(props) =>
        props.size === 'xsmall' &&
        css`
            min-height: 30px;
            padding: 3px 10px;
            font-size: 12px;
        `};
    ${(props) =>
        props.size === 'large' &&
        css`
            min-height: 48px;
            padding: 0 22px;
        `};
    ${(props) =>
        props.size === 'xlarge' &&
        css`
            min-height: 52px;
            padding: 0 22px;
            width: 100%;
        `};

    &:disabled {
        opacity: 0.55;
        cursor: default;
    }
`;

type ComponentProps = Omit<JSX.IntrinsicElements['button'], 'ref' | keyof Props> & Props;

const Button: React.FC<ComponentProps> = ({ children, isLoading, ...props }) => (
    <ButtonStyle {...props}>
        {isLoading && (
            <div css={tw`flex absolute justify-center items-center w-full h-full left-0 top-0`}>
                <Spinner size={'small'} />
            </div>
        )}
        <span css={isLoading ? tw`text-transparent` : undefined}>{children}</span>
    </ButtonStyle>
);

type LinkProps = Omit<JSX.IntrinsicElements['a'], 'ref' | keyof Props> & Props;

const LinkButton: React.FC<LinkProps> = (props) => <ButtonStyle as={'a'} {...props} />;

export { LinkButton, ButtonStyle };
export default Button;
