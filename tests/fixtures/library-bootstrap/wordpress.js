// Supply only WordPress's script globals. The application, CSS and lazy chunks
// are served from the real production build rather than a second UI entrypoint.
import * as React from 'react';
import * as ReactDOM from 'react-dom';
import * as ReactDOMClient from 'react-dom/client';
import * as ReactJSXRuntime from 'react/jsx-runtime';
import * as element from '@wordpress/element';
import * as i18n from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

window.React = React;
window.ReactDOM = { ...ReactDOM, ...ReactDOMClient };
window.ReactJSXRuntime = ReactJSXRuntime;
window.wp = { element, i18n, apiFetch };
