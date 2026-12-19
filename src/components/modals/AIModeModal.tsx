import type { CategoryRow } from '../../utils/categoryRegistry';
import type { EditorResourceType } from '../form/editorTypeRegistry';
import { useState, useEffect, useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Modal from '../Modal';
import ItemAutocomplete from '../form/ItemAutocomplete';
import { getSystemPrompt } from '../../utils/aiPrompts';
import { readAIImport, type ConfiguredAIImport } from './aiImportData';
import Icon from '../Icon';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { useNotifications } from '../../contexts/NotificationsContext';

interface AIModeModalProps {
    isOpen: boolean;
    onClose: () => void;
    onDataParsed: (data: ConfiguredAIImport) => void;
    types: readonly EditorResourceType[];
    categories: readonly CategoryRow[];
}

const AIModeModal = ({ isOpen, onClose, onDataParsed, types, categories }: AIModeModalProps) => {
    const [step, setStep] = useState(1); // 1: Config, 2: Copy Prompt, 3: Paste JSON
    const [selectedTypeId, setSelectedTypeId] = useState('');
    const [parentItem, setParentItem] = useState<{ id: number; title: string } | null>(null);
    const [inputText, setInputText] = useState('');
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState('');
    const [generatedPrompt, setGeneratedPrompt] = useState('');
    const { notify } = useNotifications();
    const copyOwner = useMemo(() => ({ isCurrent: () => isOpen && step === 2 }), [isOpen, step]);
    const clipboard = useCopyFeedback(copyOwner, generatedPrompt, (copied) => {
        if (!copied) notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
    });
    const copySuccess = clipboard.copiedKey === 'prompt';
    const [importSuccess, setImportSuccess] = useState(false);

    const closeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const typeSelectRef = useRef<HTMLSelectElement>(null);
    const stepTwoHeadingRef = useRef<HTMLHeadingElement>(null);
    const stepThreeHeadingRef = useRef<HTMLHeadingElement>(null);
    const pendingStepFocus = useRef<number | null>(null);
    const goToStep = (nextStep: number) => {
        pendingStepFocus.current = nextStep;
        setStep(nextStep);
    };
    const owner = useMemo(
        () => ({ isOpen, step, selectedTypeId, parent: parentItem?.id }),
        [isOpen, step, selectedTypeId, parentItem?.id],
    );
    const current = useRef<{ owner: typeof owner; onClose: () => void } | null>(null);
    useLayoutEffect(() => {
        const value = { owner, onClose };
        current.current = value;
        return () => {
            if (current.current === value) current.current = null;
        };
    }, [owner, onClose]);
    useEffect(
        () => () => {
            if (closeTimer.current !== null) clearTimeout(closeTimer.current);
            closeTimer.current = null;
        },
        [owner],
    );

    const selectedTypeObj = useMemo(
        () => types.find((t) => String(t.id) === String(selectedTypeId)),
        [selectedTypeId, types],
    );

    // Reset on Open
    useEffect(() => {
        if (isOpen) {
            setStep(1);
            setInputText('');
            setError('');
            setImportSuccess(false);
        }
    }, [isOpen]);

    useEffect(() => {
        const targetStep = pendingStepFocus.current;
        if (!isOpen || targetStep === null || targetStep !== step) return;
        pendingStepFocus.current = null;
        const target =
            step === 1
                ? typeSelectRef.current
                : step === 2
                  ? stepTwoHeadingRef.current
                  : stepThreeHeadingRef.current;
        target?.focus();
    }, [isOpen, step]);

    // Generate Prompt when moving to Step 2
    const handleGeneratePrompt = () => {
        if (!selectedTypeObj) return;

        // Extract allowed roles from type config or default
        const rolesStr = selectedTypeObj.allowed_roles || 'Author,Editor,Contributor';
        const allowedRoles = rolesStr.split(',').map((r: string) => r.trim());

        const prompt = getSystemPrompt({
            typeSlug: selectedTypeObj.slug,
            typeName: selectedTypeObj.name,
            parentTitle: parentItem?.title,
            allowedRoles: allowedRoles,
            categoryList: categories
                .map(
                    ({ category, depth }) =>
                        `${'  '.repeat(depth)}ID: ${category.id} | Name: ${category.name}`,
                )
                .join('\n'),
        });

        setGeneratedPrompt(prompt);
        goToStep(2);
    };

    const handleCopyPrompt = () => {
        void clipboard.copy(generatedPrompt, 'prompt');
    };

    const handleProcess = () => {
        if (!inputText.trim()) return;
        setIsLoading(true);
        setError('');

        try {
            if (!selectedTypeObj || current.current?.owner !== owner || !isOpen)
                throw new Error('Import context changed.');
            const data = readAIImport(
                inputText,
                new Set(categories.map(({ category }) => category.id)),
            );
            const finalData: ConfiguredAIImport = {
                ...data,
                type_term_id: String(selectedTypeObj.id),
                parent_id: parentItem?.id || '',
            };
            onDataParsed(finalData);
            setImportSuccess(true);
            if (closeTimer.current !== null) clearTimeout(closeTimer.current);
            closeTimer.current = setTimeout(() => {
                closeTimer.current = null;
                if (current.current?.owner === owner && owner.isOpen && owner.step === 3)
                    current.current.onClose();
            }, 1000);
        } catch {
            setError(
                __(
                    'Could not import this JSON. Check the metadata fields and current category IDs, then try again.',
                    'free-library',
                ),
            );
        }
        setIsLoading(false);
    };

    return (
        <Modal
            title={__('AI-Assisted Import', 'free-library')}
            isOpen={isOpen}
            onClose={onClose}
            className="free-library-modal-large"
            trapFocus
        >
            <div className="space-y-6 p-1">
                {/* --- STEP 1: CONTEXT --- */}
                {step === 1 && (
                    <div className="animate-fade-in">
                        <p className="fl-text-muted mb-4 text-sm">
                            {__(
                                'First, tell us what you are adding. We will generate a strict system prompt for you to use with an AI (like ChatGPT, Claude, or Gemini).',
                                'free-library',
                            )}
                        </p>

                        <div className="mb-4">
                            <label
                                htmlFor="ai-resource-type"
                                className="block text-sm font-bold fl-text-text mb-1"
                            >
                                {__('Resource Type', 'free-library')}
                            </label>
                            <select
                                ref={typeSelectRef}
                                id="ai-resource-type"
                                className="w-full p-2 border fl-border-control-border rounded"
                                value={selectedTypeId}
                                onChange={(e) => {
                                    setSelectedTypeId(e.target.value);
                                    setParentItem(null);
                                }}
                            >
                                <option value="">{__('Select Type...', 'free-library')}</option>
                                {types.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        {(selectedTypeObj?.logical_archetype === 'unit' ||
                            selectedTypeObj?.logical_archetype === 'auxiliary') && (
                            <div className="fl-bg-selection border fl-border-border p-4 rounded-lg mb-4">
                                <span className="block text-sm font-bold fl-text-link mb-1">
                                    {__('Parent Item', 'free-library')}
                                </span>
                                <p className="text-xs fl-text-link mb-2">
                                    {__(
                                        'This item belongs to a container (e.g. Journal, Course). Select it to give the AI context.',
                                        'free-library',
                                    )}
                                </p>
                                <ItemAutocomplete
                                    targetKey={selectedTypeId}
                                    placeholder={__('Search for Parent...', 'free-library')}
                                    onSelect={(item) => setParentItem(item)}
                                />
                                {parentItem && (
                                    <div className="mt-2 text-sm fl-text-success font-medium flex items-center">
                                        <Icon name="yes" className="mr-1" />
                                        {__('Linked:', 'free-library')} {parentItem.title}
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="flex justify-end pt-4">
                            <button
                                className={primaryButtonClass}
                                disabled={!selectedTypeId}
                                onClick={handleGeneratePrompt}
                            >
                                {__('Generate Instructions', 'free-library')} &rarr;
                            </button>
                        </div>
                    </div>
                )}

                {/* --- STEP 2: COPY PROMPT --- */}
                {step === 2 && (
                    <div className="animate-fade-in">
                        <div className="fl-bg-info-surface border fl-border-border rounded-lg p-4 mb-4">
                            <h3
                                ref={stepTwoHeadingRef}
                                tabIndex={-1}
                                className="font-bold fl-text-info mb-2 flex items-center"
                            >
                                <Icon name="clipboard" className="mr-2" />
                                {__('1. Copy Instructions', 'free-library')}
                            </h3>
                            <p className="text-sm fl-text-info mb-3">
                                {__(
                                    'Copy this system prompt. Paste it into your AI chat (ChatGPT, Claude, etc). Then, paste your raw text, citation, or upload your file/image to the AI.',
                                    'free-library',
                                )}
                            </p>

                            <div className="relative">
                                <label htmlFor="ai-generated-prompt" className="sr-only">
                                    {__('Generated AI instructions', 'free-library')}
                                </label>
                                <textarea
                                    id="ai-generated-prompt"
                                    readOnly
                                    value={generatedPrompt}
                                    className="w-full h-32 p-3 text-xs font-mono fl-bg-surface border fl-border-border rounded resize-none focus:outline-none fl-text-muted"
                                />
                                <button
                                    type="button"
                                    onClick={handleCopyPrompt}
                                    disabled={clipboard.pending}
                                    className={`absolute top-2 right-2 px-3 py-1.5 rounded text-xs font-bold shadow-sm transition-all ${
                                        copySuccess
                                            ? 'bg-green-500 text-white border-green-600'
                                            : 'bg-indigo-600 text-white hover:bg-indigo-700 border-indigo-600'
                                    }`}
                                >
                                    {copySuccess
                                        ? __('Copied!', 'free-library')
                                        : __('Copy Prompt', 'free-library')}
                                </button>
                            </div>
                        </div>

                        <div className="flex justify-between items-center pt-4">
                            <button
                                className="fl-text-muted text-sm hover:underline"
                                onClick={() => goToStep(1)}
                            >
                                {__('Back', 'free-library')}
                            </button>
                            <button className={primaryButtonClass} onClick={() => goToStep(3)}>
                                {__('I have the JSON', 'free-library')} &rarr;
                            </button>
                        </div>
                    </div>
                )}

                {/* --- STEP 3: PASTE RESULT --- */}
                {step === 3 && (
                    <div className="animate-fade-in">
                        <h3
                            ref={stepThreeHeadingRef}
                            tabIndex={-1}
                            className="font-bold fl-text-text mb-2 flex items-center"
                        >
                            <Icon name="download" className="mr-2" />
                            {__('2. Paste AI Response', 'free-library')}
                        </h3>
                        <p className="text-sm fl-text-muted mb-3">
                            {__(
                                'Paste the JSON code block the AI generated for you below.',
                                'free-library',
                            )}
                        </p>

                        <label htmlFor="ai-response-json" className="sr-only">
                            {__('AI response JSON', 'free-library')}
                        </label>
                        <textarea
                            id="ai-response-json"
                            className="w-full h-64 p-3 border fl-border-control-border rounded font-mono text-sm focus:fl-ring-focus focus:fl-border-focus"
                            placeholder='{ "title": "Example", ... }'
                            value={inputText}
                            onChange={(e) => setInputText(e.target.value)}
                        />

                        {error && (
                            <div className="mt-3 p-3 fl-bg-danger-surface fl-text-danger border fl-border-danger rounded text-sm flex items-start">
                                <Icon name="warning" className="mr-2 mt-0.5" />
                                {error}
                            </div>
                        )}

                        {importSuccess && (
                            <div className="mt-4 p-4 fl-bg-success-surface fl-text-success border fl-border-border rounded flex items-center shadow-sm">
                                <Icon name="yes-alt" className="mr-2 text-xl" />
                                <strong>
                                    {__('Success! Data imported into form.', 'free-library')}
                                </strong>
                            </div>
                        )}

                        <div className="flex justify-between items-center pt-4 border-t fl-border-border mt-4">
                            <button className={secondaryButtonClass} onClick={() => goToStep(2)}>
                                {__('Back to Instructions', 'free-library')}
                            </button>
                            <button
                                className={primaryButtonClass}
                                onClick={handleProcess}
                                disabled={isLoading || !inputText || importSuccess}
                            >
                                {isLoading
                                    ? __('Processing...', 'free-library')
                                    : __('Import Data', 'free-library')}
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </Modal>
    );
};

export default AIModeModal;
